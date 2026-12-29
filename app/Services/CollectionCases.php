<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Collection as FollowUp;
use App\Models\CollectionCase;
use App\Models\DunningRule;
use App\Models\Loan;
use App\Models\LoanRestructure;
use App\Models\User;
use App\Support\MessageText;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Opens a case when a loan falls late, follows it, sends the reminders, and closes it when the loan is paid up. */
class CollectionCases
{
    /** From best to worst, as the nightly work writes them on the loan. */
    private const CLASSES = ['Current', 'Especially Mentioned', 'Substandard', 'Doubtful', 'Loss'];

    /** Bring the case of a loan up to date with what the loan owes today. */
    public function look(Loan $loan, Carbon $asOf): ?CollectionCase
    {
        return DB::transaction(function () use ($loan, $asOf): ?CollectionCase {
            Loan::withoutGlobalScopes()->whereKey($loan->id)->lockForUpdate()->first();
            $case = CollectionCase::withoutGlobalScopes()->where('loan_id', $loan->id)->whereNull('closed_on')->first();
            $days = $loan->daysOverdue($asOf);
            if ($days <= 0) {
                $case && $this->finish($case, 'Resolved', $asOf, $loan->status === 'Written_Off' ? 'The loan was written off' : 'Nothing is late any more');

                return null;
            }

            $class = $loan->classification && $loan->classification !== 'Current' ? $loan->classification : 'Current';
            $amount = (float) $loan->schedules()->where('balance', '>', 0)->whereDate('due_date', '<', $asOf->toDateString())->sum('balance');
            if ($case) {
                $was = $case->class;
                $case->update(['days_late' => $days, 'amount_late' => $amount, 'class' => $class]);
                if ($was !== $class) {
                    $case->note($this->rank($class) > $this->rank($was) ? 'Worse' : 'Better', "{$was} to {$class}");
                }
                $this->checkPromise($case, $loan);

                return $case;
            }

            // Somebody gave this case up. It opens again only when the loan gets worse.
            $last = CollectionCase::withoutGlobalScopes()->where('loan_id', $loan->id)->where('status', 'Closed')->latest('id')->first();
            if ($last && $asOf->copy()->subDays($days)->lte($last->closed_on) && $this->rank($class) <= $this->rank($last->class)) {
                return null;
            }

            $case = CollectionCase::create([
                'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'status' => 'Open', 'class' => $class, 'days_late' => $days, 'amount_late' => $amount,
                'assigned_to' => $this->whoever($loan), 'opened_on' => $asOf->toDateString(), 'next_action_on' => $asOf->toDateString(),
            ]);
            $case->note('Opened');

            return $case;
        });
    }

    /** What was said in a call or a visit decides what comes next. */
    public function followed(FollowUp $followUp, Loan $loan, ?string $nextOn): void
    {
        $case = $loan->collectionCase()->first() ?? $this->look($loan, today());
        if (! $case) {
            return;
        }
        $followUp->update(['collection_case_id' => $case->id]);
        $case->update([
            'status' => $followUp->promise_date ? 'Promised' : ($case->status === 'Hardship' ? 'Hardship' : 'In_Progress'),
            'next_action_on' => $nextOn ?? $followUp->promise_date?->copy()->addDay()->toDateString(),
        ]);
    }

    public function assign(CollectionCase $case, User $to, User $by): void
    {
        $case->update(['assigned_to' => $to->id]);
        $case->note('Assigned', 'Given to '.$to->name, userId: $by->id);
        AuditLog::record('REASSIGN', $case, $case->loan->loan_no, 'Case given to '.$to->name);
    }

    /** The borrower asks for help. Reminders stop until somebody decides about new terms. */
    public function hardship(CollectionCase $case, string $reason, User $by): void
    {
        $this->ensureOpen($case);
        $case->update(['status' => 'Hardship', 'next_action_on' => today()->toDateString()]);
        $case->note('Hardship', $reason, userId: $by->id);
        AuditLog::record('HARDSHIP', $case, $case->loan->loan_no, $reason);
    }

    public function close(CollectionCase $case, string $reason, User $by): void
    {
        $this->ensureOpen($case);
        $this->finish($case, 'Closed', today(), $reason, $by->id);
        AuditLog::record('CLOSE', $case, $case->loan->loan_no, 'Case closed: '.$reason);
    }

    /**
     * Send the reminder that a rule asks for, if one is due.
     *
     * @return bool Whether something was sent.
     */
    public function remind(CollectionCase $case, Carbon $today): bool
    {
        $loan = Loan::withoutGlobalScopes()->with(['client' => fn ($query) => $query->withoutGlobalScopes()->with('savingsAccounts'), 'schedules', 'loanOfficer'])->findOrFail($case->loan_id);
        // The borrower may have paid since last night.
        $case = $this->look($loan, $today);
        if (! $case || $case->status === 'Hardship' || $loan->frozen_on || ! $loan->client) {
            return false;
        }
        $rule = $this->ruleFor($case, $loan);
        $last = $rule ? $case->events()->where('event', 'Reminder')->first()?->created_at : null;
        if (! $rule || ($last && $last->copy()->startOfDay()->addDays($rule->every_days)->gt($today))) {
            return false;
        }

        $text = MessageText::fill($rule->message, $loan->client, $loan);
        if ($rule->channel === 'staff') {
            app(Alerts::class)->caseNeedsWork($case, $text);
        } else {
            app(Messenger::class)->toClient($loan->client, $rule->channel, 'Your loan '.$loan->loan_no, $text, $case);
        }
        $case->note('Reminder', $rule->name, $rule->id);

        return true;
    }

    /** The rule with the fewest days wins, and one made for the product before one for all. */
    public function ruleFor(CollectionCase $case, Loan $loan): ?DunningRule
    {
        return DunningRule::withoutGlobalScopes()->where('institution_id', $case->institution_id)->where('is_active', true)
            ->where('from_days', '<=', $case->days_late)->where('to_days', '>=', $case->days_late)
            ->where(fn ($query) => $query->whereNull('loan_product_id')->orWhere('loan_product_id', $loan->product_id))->get()
            ->sortBy(fn (DunningRule $rule) => [$rule->loan_product_id ? 0 : 1, $rule->to_days - $rule->from_days])->first();
    }

    /** @return Collection<int, User> Who can work on a case of this institution. */
    public function staff(int $institutionId): Collection
    {
        return User::where('institution_id', $institutionId)->where('is_active', true)->with('roles')->orderBy('name')->get()
            ->filter(fn (User $user) => Gate::forUser($user)->allows('loans.follow_up'))->values()->toBase();
    }

    private function checkPromise(CollectionCase $case, Loan $loan): void
    {
        $promise = $case->followUps()->withoutGlobalScopes()->whereNotNull('promise_date')->first();
        if (! $promise || ! in_array($case->status, ['Promised', 'Open', 'In_Progress'], true)) {
            return;
        }
        $state = $promise->promiseState($loan->repayments()->withoutGlobalScopes()->whereNull('reversed_at')->get());
        if ($state === 'broken') {
            $case->update(['status' => 'Broken', 'next_action_on' => today()->toDateString()]);
            $case->note('Broken', 'TZS '.number_format((float) $promise->promise_amount).' did not come by '.$promise->promise_date->format('d M Y'));
        } elseif ($state === 'kept' && $case->status === 'Promised') {
            $case->update(['status' => 'In_Progress']);
            $case->note('Kept', 'TZS '.number_format((float) $promise->promise_amount).' came as promised');
        }
    }

    /** The officer of the loan; else whoever has the fewest cases, at the same branch first. */
    private function whoever(Loan $loan): ?int
    {
        $staff = $this->staff($loan->institution_id);
        if ($staff->contains('id', $loan->loan_officer_id)) {
            return $loan->loan_officer_id;
        }
        $busy = CollectionCase::withoutGlobalScopes()->whereNull('closed_on')->whereIn('assigned_to', $staff->pluck('id'))->groupBy('assigned_to')->selectRaw('assigned_to, COUNT(*) as cases')->pluck('cases', 'assigned_to');

        return $staff->reject(fn (User $user) => $user->branch_only && $user->branch_id !== $loan->branch_id)
            ->sortBy(fn (User $user) => [$user->isAdministrator() ? 1 : 0, $user->branch_id === $loan->branch_id ? 0 : 1, $busy[$user->id] ?? 0])->first()?->id;
    }

    private function finish(CollectionCase $case, string $status, Carbon $on, string $reason, ?int $userId = null): void
    {
        $loan = Loan::withoutGlobalScopes()->find($case->loan_id);
        $restructured = $status === 'Resolved' && LoanRestructure::withoutGlobalScopes()->where('loan_id', $case->loan_id)->where('status', 'Approved')->whereDate('approved_at', '>=', $case->opened_on)->exists();
        $case->update(['status' => $status, 'closed_on' => $on->toDateString(), 'close_reason' => $restructured && $loan?->status !== 'Written_Off' ? 'The loan got new terms' : $reason, 'next_action_on' => null] + ($status === 'Resolved' ? ['days_late' => 0, 'amount_late' => 0] : []));
        $case->note($status, $case->close_reason, userId: $userId);
    }

    private function ensureOpen(CollectionCase $case): void
    {
        if ($case->fresh()?->closed_on) {
            throw new \DomainException('This case is already closed.');
        }
    }

    private function rank(string $class): int
    {
        return (int) array_search($class, self::CLASSES, true);
    }
}
