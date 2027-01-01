<?php

namespace App\Services;

use App\Models\PayrollEmployee;
use App\Models\PayrollExtra;
use App\Models\PayrollSalary;
use App\Support\LeaveRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the Employment and Labour Relations Act (Cap. 366, ss. 31 and 41-44) gives someone who leaves, paid with the last salary. */
class StaffExit
{
    /** @var array<string, bool> Reason => the employer owes severance for it (s. 42). */
    public const KINDS = [
        'Resigned' => false, 'Contract ended' => false, 'Retired' => false, 'Position closed' => true,
        'Dismissed for misconduct' => false, 'Dismissed for another reason' => true, 'Died' => false,
    ];

    public const NOTICE = ['worked' => 'Notice was worked or is not needed', 'paid' => 'We pay in place of notice', 'owed' => 'The employee refused to work the notice'];

    public function __construct(private readonly Payroll $payroll) {}

    /** @return array{amounts: array<string, float>, notes: array<string, string>} Suggested amounts by kind, and how each was found. */
    public function propose(PayrollEmployee $employee, CarbonImmutable $last, string $kind, string $notice, int $daysAWeek): array
    {
        $basic = $employee->basicOn($last);
        $daily = $basic / (PayrollExtra::WEEKS * $daysAWeek);
        $started = CarbonImmutable::parse($employee->joining_date);
        $years = (int) $started->diffInYears($last->addDay());
        $severance = self::KINDS[$kind] ? min(10, $years) : 0;

        // One day for every thirteen days of this leave year, less what was taken.
        [$cycle] = LeaveRules::cycle($employee, 'Annual', $last);
        $earned = intdiv((int) $cycle->diffInDays($last) + 1, 13);
        $left = $earned - LeaveRules::used($employee, 'Annual', $last);
        // Leave of the year before can still be taken for six months, so it is still owed.
        $before = $cycle > $started && $last < $cycle->addMonthsNoOverflow(6) ? max(0, LeaveRules::TYPES['Annual']['days'] - LeaveRules::used($employee, 'Annual', $cycle->subDay())) : 0;
        // Days taken beyond what this year has earned came out of the year before.
        $before = max(0, $before + min(0, $left));
        $left = max(0, $left);

        return [
            'amounts' => array_map(fn (float $amount) => round($amount, 2), [
                'Severance pay' => 7 * $daily * $severance,
                'Pay in place of notice' => $notice === 'paid' ? $basic : 0.0,
                'Leave not taken' => $left * $daily + $before / LeaveRules::TYPES['Annual']['days'] * $basic,
                'Transport home' => 0.0,
                'Notice not worked' => $notice === 'owed' ? $basic : 0.0,
            ]),
            'notes' => [
                'Severance pay' => $severance ? "7 days’ basic wage for each of {$severance} full years" : (self::KINDS[$kind] ? 'Needs one full year of service' : 'Not due for this reason'),
                'Pay in place of notice' => 'One month’s basic salary; the law asks for at least 28 days',
                'Leave not taken' => "{$left} days of this leave year".($before ? " and {$before} days of the year before" : ''),
                'Transport home' => $employee->place_of_recruitment ? 'Fare to '.$employee->place_of_recruitment : 'Only if the employee was recruited somewhere else',
                'Notice not worked' => 'Taken from the last salary',
            ],
        ];
    }

    /** @param  array<string, float>  $amounts */
    public function record(PayrollEmployee $employee, CarbonImmutable $last, string $kind, ?string $reason, array $amounts): void
    {
        DB::transaction(function () use ($employee, $last, $kind, $reason, $amounts): void {
            $month = $last->format('Y-m');
            $this->payroll->ensureOpen($employee, $month);
            $later = PayrollSalary::where('employee_id', $employee->id)->where('payroll_month', '>', $month)->where('status', '!=', 'Cancelled')->get();
            if ($approved = $later->firstWhere('status', '!=', 'Draft')) {
                throw ValidationException::withMessages(['last_day' => "The salary of {$approved->payroll_month} is already approved, so the last day cannot be before that month."]);
            }
            $later->each->update(['status' => 'Cancelled']);
            $this->forget($employee);
            $employee->update(['exit_date' => $last, 'exit_kind' => $kind, 'exit_reason' => $reason]);

            foreach (array_filter($amounts, fn (float $amount) => $amount > 0) as $name => $amount) {
                PayrollExtra::create(['institution_id' => $employee->institution_id, 'employee_id' => $employee->id, 'payroll_month' => $month, 'kind' => $name, 'amount' => $amount, 'created_by' => Auth::id()]);
            }
            $this->payroll->refreshDrafts(null, $employee->id);
            if ($last->lte(today())) {
                $this->finish($employee);
            }
        });
    }

    /** The last day has passed: off the active staff, and no longer able to sign in. */
    public function finish(PayrollEmployee $employee): void
    {
        $employee->update(['status' => 'Inactive']);
        if ($employee->user_id !== Auth::id()) {
            $employee->user?->update(['is_active' => false]);
        }
    }

    public function undo(PayrollEmployee $employee): void
    {
        DB::transaction(function () use ($employee): void {
            $this->forget($employee);
            $employee->update(['status' => 'Active', 'exit_date' => null, 'exit_kind' => null, 'exit_reason' => null]);
            $employee->user?->update(['is_active' => true]);
            $this->payroll->refreshDrafts(null, $employee->id);
        });
    }

    /** Final dues written down before and not paid yet. */
    private function forget(PayrollEmployee $employee): void
    {
        PayrollExtra::where('employee_id', $employee->id)->whereIn('kind', array_keys(PayrollExtra::LEAVING))->get()
            ->reject(fn (PayrollExtra $extra) => $this->payroll->isClosed($employee->id, $extra->payroll_month))->each->delete();
    }
}
