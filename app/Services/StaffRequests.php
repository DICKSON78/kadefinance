<?php

namespace App\Services;

use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Models\StaffAdvance;
use App\Models\User;
use App\Support\LeaveRules;
use App\Support\PayRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Leave and salary advances, asked for by the employee or written down by the office. The same rules apply to both. */
class StaffRequests
{
    public function __construct(private readonly Alerts $alerts) {}

    /** @return array<string, list<mixed>> */
    public static function leaveRules(): array
    {
        return [
            'leave_type' => ['required', Rule::in(array_keys(LeaveRules::TYPES))],
            'leave_from' => ['required', 'date'],
            'leave_to' => ['required', 'date', 'after_or_equal:leave_from'],
            'expected_on' => ['nullable', Rule::requiredIf(fn () => request('leave_type') === LeaveRules::UNTIL_TERM), 'date', 'after:leave_from'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function advanceRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1000'],
            'months' => ['required', 'integer', 'min:1', 'max:24'],
            // The salary of the month before may still be open.
            'first_month' => ['required', 'date_format:Y-m', 'after_or_equal:'.today()->startOfMonth()->subMonth()->format('Y-m')],
            'reason' => ['nullable', 'string', 'max:255'],
            // Section 28 of the Act: nothing is taken from pay without written agreement.
            'agreed' => ['accepted'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function leave(PayrollEmployee $employee, array $data): PayrollLeave
    {
        $leave = new PayrollLeave([
            'employee_id' => $employee->id, 'leave_type' => $data['leave_type'], 'leave_from' => $data['leave_from'], 'leave_to' => $data['leave_to'],
            'total_days' => (int) CarbonImmutable::parse($data['leave_from'])->diffInDays(CarbonImmutable::parse($data['leave_to'])) + 1,
            'reason' => $data['reason'] ?? null, 'status' => 'Pending', 'created_by' => Auth::id(),
            'expected_on' => $data['leave_type'] === LeaveRules::UNTIL_TERM ? $data['expected_on'] : null, 'is_granted' => (bool) ($data['is_granted'] ?? false),
        ]);
        $this->ensureLeaveAllowed($employee, $leave);
        $leave->save();
        $this->alerts->staffRequest($employee, "{$leave->total_days} days of ".strtolower($leave->leave_type).' leave', 'hr.leaves');

        return $leave;
    }

    public function ensureLeaveAllowed(PayrollEmployee $employee, PayrollLeave $leave): void
    {
        $type = $leave->leave_type;
        $limit = LeaveRules::TYPES[$type]['days'] ?? null;
        // Requests still waiting count too, or two of them could pass the limit together.
        $left = $limit === null ? null : $limit - LeaveRules::used($employee, $type, $leave->leave_from, ['Approved', 'Pending'], $leave->id);
        if ($type === 'Annual') {
            // What is left of the year before counts only for the days before its last day.
            $annual = LeaveRules::annual($employee, $leave->leave_from, ['Approved', 'Pending'], $leave->id);
            $left = $annual['left'] + min($annual['carried'], max(0, (int) CarbonImmutable::parse($leave->leave_from)->startOfDay()->diffInDays($annual['until'], false) + 1));
            $limit = $left > $limit ? $left : $limit;
        }
        $isNew = (LeaveRules::TYPES[$type]['paid'] ?? false) && ! $leave->is_granted && $employee->joining_date && $employee->joining_date->copy()->addMonthsNoOverflow(LeaveRules::MONTHS_BEFORE_LEAVE)->gt($leave->leave_from);
        $clash = $employee->leaves->whereIn('status', ['Pending', 'Approved'])->first(fn (PayrollLeave $other) => $other->id !== $leave->id
            && $other->leave_from <= $leave->leave_to && $other->leave_to >= $leave->leave_from);

        $problem = match (true) {
            ! LeaveRules::allows($employee, $type) => "{$type} leave does not apply to {$employee->full_name}.",
            $clash !== null => "{$employee->full_name} already has leave from {$clash->leave_from->format('d M')} to {$clash->leave_to->format('d M Y')}.",
            $isNew => 'Paid leave is owed after '.LeaveRules::MONTHS_BEFORE_LEAVE." months of service; {$employee->full_name} started on {$employee->joining_date->format('d M Y')}. The office can still give it, or it can be unpaid leave.",
            $type === LeaveRules::UNTIL_TERM && ($leave->expected_on === null || $leave->leave_to->gt($leave->expected_on)) => 'This leave ends at the latest on the day the birth was expected'.($leave->expected_on ? ', '.$leave->expected_on->format('d M Y') : '').'. Ordinary maternity leave is asked for on its own.',
            $left !== null && $leave->total_days > $left => "Only {$left} of {$limit} days of ".strtolower($type).' leave are left in this cycle. Ask for the rest as unpaid leave.',
            $type === 'Unpaid' && $leave->total_days > LeaveRules::UNPAID_LIMIT => 'Unpaid leave can be at most '.LeaveRules::UNPAID_LIMIT.' days at a time.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['leave_type' => $problem]);
        }
    }

    /** @param  array<string, mixed>  $data */
    public function advance(PayrollEmployee $employee, array $data): StaffAdvance
    {
        $this->ensureAdvanceAllowed($employee, (float) $data['amount'], (int) $data['months']);
        $advance = $employee->advances()->create([
            'institution_id' => $employee->institution_id, 'amount' => $data['amount'], 'months' => $data['months'],
            'first_month' => $data['first_month'], 'reason' => $data['reason'] ?? null, 'status' => 'Pending', 'created_by' => Auth::id(),
        ]);
        $this->alerts->staffRequest($employee, 'a salary advance of TZS '.number_format((float) $advance->amount), 'hr.advances');

        return $advance;
    }

    /** An advance is part of the pay given early, so what is owed stays within what the salary can give back. */
    public function ensureAdvanceAllowed(PayrollEmployee $employee, float $amount, int $months, ?int $except = null): void
    {
        $rules = PayRules::settings($employee->institution_id);
        $basic = $employee->basicOn(today());
        $open = $employee->advances()->whereIn('status', ['Pending', 'Active'])->when($except, fn ($query) => $query->whereKeyNot($except))->get();
        $owed = $open->sum(fn (StaffAdvance $one) => $one->balance());
        $most = max(0, floor($basic * $rules['advance_times'] - $owed));
        $monthly = ceil($amount / $months) + $open->sum(fn (StaffAdvance $one) => min($one->installment(), $one->balance()));
        $part = floor($basic * $rules['advance_part'] / 100);
        $problem = match (true) {
            $basic <= 0 => ['amount' => "{$employee->full_name} has no basic salary yet, so no advance can be taken back from it."],
            $amount > $most => ['amount' => 'At most TZS '.number_format($most)." for {$employee->full_name}: advances may reach {$rules['advance_times']} months of basic salary".($owed > 0 ? ', and TZS '.number_format($owed).' is still owed.' : '.')],
            $monthly > $part => ['months' => 'TZS '.number_format($monthly)." would be taken each month. At most {$rules['advance_part']}% of the basic salary may be, TZS ".number_format($part).'. Spread it over more months.'],
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages($problem);
        }
    }

    /**
     * Nobody touches their own pay. The director may, having nobody above, and so may whoever is the only one who can do it.
     */
    public static function mayTouchPayOf(User $user, PayrollEmployee $employee): bool
    {
        return $employee->user_id !== $user->id || in_array('director', $user->roleCodes(), true)
            || ! User::where('institution_id', $employee->institution_id)->where('is_active', true)->whereKeyNot($user->id)->with('roles')->get()->contains(fn (User $other) => ! $other->isAuditor() && Gate::forUser($other)->allows('payroll.manage'));
    }

    public static function ensureMayTouchPayOf(User $user, PayrollEmployee $employee): void
    {
        if (! self::mayTouchPayOf($user, $employee)) {
            throw new \DomainException('This is your own pay. Someone else has to do it.');
        }
        // Whoever agrees as the second person may not be the one who gains from it either.
        $checker = app(Approvals::class)->checker();
        if ($checker && $employee->user_id === $checker->id) {
            throw new \DomainException('This is about your own pay. Someone else has to agree.');
        }
    }

    /** Nobody signs off their own request, except the director, who has nobody above. */
    public function ensureMayDecide(User $user, PayrollEmployee $employee): void
    {
        abort_if($employee->user_id === $user->id && ! in_array('director', $user->roleCodes(), true), 403, 'Someone else has to decide your own request.');
    }
}
