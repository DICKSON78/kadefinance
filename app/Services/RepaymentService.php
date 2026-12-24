<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\InsuranceClaim;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Records and reverses loan repayments, following reg. 42 of the Microfinance
 * (Non-Deposit Taking Microfinance Service Providers) Regulations, GN 679 of 2019:
 * a payment settles interest due first, then fees and charges (penalties are a
 * charge), then principal; and a client who clears the loan early pays no interest
 * for the time that remains.
 *
 * Shared by the manual repayment flow and the Clickpesa webhook.
 */
class RepaymentService
{
    /** Money above what is due pays the next installments in advance. */
    public const ADVANCE = 'advance';

    /** Money above what is due reduces the principal, and with it the coming installments. */
    public const REDUCE_PRINCIPAL = 'reduce_principal';

    private const SCHEDULE_STATE = [
        'principal', 'interest', 'fees', 'penalty', 'total', 'paid_principal', 'paid_interest',
        'paid_fees', 'paid_penalty', 'paid_total', 'balance', 'status', 'paid_at', 'penalty_accrued_to',
    ];

    public function __construct(private JournalPoster $journals) {}

    /** The amount that closes the loan on a date, rounded up to a whole shilling. */
    public function payoffAmount(Loan $loan, \DateTimeInterface $date): float
    {
        $date = Carbon::parse($date)->startOfDay();
        $schedules = $this->schedules($loan);

        if ($schedules->isEmpty()) {
            return ceil($loan->outstandingBalance);
        }

        $schedules->each(fn (RepaymentSchedule $schedule) => $this->accruePenalty($loan, $schedule, $date));

        return ceil(max(0, $this->owedToClose($schedules, $date)));
    }

    /**
     * @param  \DateTimeInterface|string  $paymentDate
     * @param  bool  $allowExcess  Accept more than is owed and hold the rest as a payable (money already collected by a gateway).
     * @param  array{user_id?: int, username?: string}  $actor  Overrides the audit actor (defaults to the authenticated user; use 'system' style actors for webhook-driven payments).
     * @param  array{center_meeting_id?: int, savings_transaction_id?: int}  $links  Where the money came from.
     * @param  string  $excessTo  What money above the installments due does: ADVANCE or REDUCE_PRINCIPAL.
     */
    public function record(
        Loan $loan,
        float $amount,
        $paymentDate,
        string $method,
        ?string $notes = null,
        ?int $createdBy = null,
        array $actor = [],
        bool $allowExcess = false,
        string $excessTo = self::ADVANCE,
        array $links = [],
    ): LoanRepayment {
        $amount = round($amount, 0);
        $date = Carbon::parse($paymentDate)->startOfDay();
        $createdBy = $createdBy ?? Auth::id();

        return DB::transaction(function () use ($loan, $amount, $date, $method, $notes, $createdBy, $actor, $allowExcess, $excessTo, $links) {
            // Serialise payments on the same loan so two of them cannot settle the same installment.
            Loan::withoutGlobalScopes()->whereKey($loan->id)->lockForUpdate()->first();
            $loan->refresh();

            $schedules = $this->schedules($loan);
            $before = $this->state($loan, $schedules);
            $schedules->each(fn (RepaymentSchedule $schedule) => $this->accruePenalty($loan, $schedule, $date));

            $owed = $schedules->isEmpty() ? $loan->outstandingBalance : $this->owedToClose($schedules, $date);

            if (! $allowExcess && $amount > ceil(max(0, $owed))) {
                throw new \DomainException('Payment exceeds the amount owed (TZS '.number_format(ceil(max(0, $owed))).').');
            }

            $closes = $amount >= $owed;
            $paid = ['principal' => 0.0, 'interest' => 0.0, 'fees' => 0.0, 'penalty' => 0.0];

            if ($schedules->isEmpty()) {
                $paid['principal'] = min($amount, $owed);
            } elseif ($closes) {
                $this->settle($schedules, $date, $paid);
            } else {
                $this->allocate($schedules, $amount, $date, $excessTo, $paid);
            }

            $schedules->each(fn (RepaymentSchedule $schedule) => $this->refreshTotals($schedule, $date)->save());

            $repayment = LoanRepayment::create([
                'loan_id' => $loan->id,
                'payment_no' => 'RCP-'.str_pad((LoanRepayment::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'payment_date' => $date->toDateString(),
                'amount' => $amount,
                ...$paid,
                'payment_method' => $method,
                'notes' => $notes,
                'state_before' => $before,
                ...$links,
                'created_by' => $createdBy,
            ]);

            $this->journals->post($this->journals->repayment($loan, $repayment, round($amount - array_sum($paid), 2)));

            if ($closes) {
                $loan->update(['status' => 'Paid', 'closed_date' => $date->toDateString()]);
            }

            $this->audit($loan, 'REPAY', 'Repayment '.$repayment->payment_no.' TZS '.number_format($amount, 2), $actor + ['user_id' => $createdBy]);

            return $repayment;
        });
    }

    /**
     * Undo a repayment recorded by mistake: the schedule returns to what it was before
     * it, and a reversing journal is posted today. Later payments must go first, because
     * their split depends on this one.
     */
    public function reverse(LoanRepayment $repayment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($repayment, $reason, $userId) {
            $loan = Loan::withoutGlobalScopes()->whereKey($repayment->loan_id)->lockForUpdate()->firstOrFail();
            $repayment->refresh();
            $before = $repayment->state_before;

            if ($repayment->reversed_at) {
                throw new \DomainException('This payment has already been reversed.');
            }
            if ($repayment->payment_method === JournalPoster::TOP_UP) {
                throw new \DomainException('This loan was cleared by a new loan, so the payment stands as long as that loan does.');
            }
            if (! $before) {
                throw new \DomainException('This payment was recorded before reversals were supported and cannot be undone automatically.');
            }
            if ($loan->repayments()->where('id', '>', $repayment->id)->exists()) {
                throw new \DomainException('Reverse the later payments on this loan first.');
            }
            if ($loan->status === 'Written_Off' || (int) $loan->restructure_count !== $before['restructure_count']) {
                throw new \DomainException('The loan was restructured or written off after this payment, so it cannot be reversed.');
            }

            foreach ($before['schedules'] as $id => $values) {
                RepaymentSchedule::withoutGlobalScopes()->findOrFail($id)->forceFill($values)->save();
            }

            $loan->update(['status' => $before['status'], 'closed_date' => $before['closed_date']]);
            $repayment->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);

            if ($repayment->savingsTransaction) {
                app(SavingsService::class)->returnLoanPayment($repayment->savingsTransaction, $reason, $userId);
            }

            InsuranceClaim::withoutGlobalScopes()->where('repayment_id', $repayment->id)
                ->update(['status' => 'Approved', 'repayment_id' => null, 'amount_paid' => null, 'paid_on' => null]);

            if ($journal = $this->journals->existing('loan_repayment', $repayment->id)) {
                $this->journals->post($this->journals->reversal($journal, 'loan_repayment_reversal', $repayment->id, $reason, $userId));
            }

            $this->audit($loan, 'REVERSE', 'Reversed '.$repayment->payment_no.' TZS '.number_format((float) $repayment->amount, 2).': '.$reason, ['user_id' => $userId]);
        });
    }

    /** @return Collection<int, RepaymentSchedule> */
    private function schedules(Loan $loan): Collection
    {
        return $loan->schedules()->where('status', '!=', 'Written_Off')->orderBy('installment_no')->get();
    }

    /**
     * Add the late penalty since it was last worked out. A percentage applies per 30 days
     * to the unpaid principal of the late installment; a flat penalty is charged once.
     */
    private function accruePenalty(Loan $loan, RepaymentSchedule $schedule, Carbon $date): void
    {
        $rate = (float) $loan->penalty_rate;

        if ($rate <= 0 || $schedule->isFullyPaid() || ! $schedule->due_date?->lt($date)) {
            return;
        }

        if ($loan->penalty_type === 'flat') {
            $charge = $schedule->penalty_accrued_to ? 0 : $rate;
        } else {
            $from = $schedule->penalty_accrued_to?->gt($schedule->due_date) ? $schedule->penalty_accrued_to : $schedule->due_date;
            $days = $from->lt($date) ? (int) $from->diffInDays($date) : 0;
            $charge = round(($schedule->principal - $schedule->paid_principal) * $rate / 100 * $days / 30);
        }

        $schedule->penalty = (float) $schedule->penalty + $charge;
        if (! $schedule->penalty_accrued_to?->gt($date)) {
            $schedule->penalty_accrued_to = $date->copy();
        }
    }

    /**
     * Principal, fees and penalties outstanding plus interest up to the date. Negative
     * when interest paid in advance exceeds everything else.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function owedToClose(Collection $schedules, Carbon $date): float
    {
        return round($schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal
            + $schedule->fees - $schedule->paid_fees
            + $schedule->penalty - $schedule->paid_penalty
            + $schedule->interestEarnedBy($date) - $schedule->paid_interest), 2);
    }

    /**
     * Close every installment, dropping interest that has not been earned yet.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @param  array<string, float>  $paid
     */
    private function settle(Collection $schedules, Carbon $date, array &$paid): void
    {
        foreach ($schedules as $schedule) {
            $schedule->interest = $schedule->interestEarnedBy($date);

            foreach (array_keys($paid) as $component) {
                $paid[$component] = round($paid[$component] + $schedule->{$component} - $schedule->{'paid_'.$component}, 2);
                $schedule->{'paid_'.$component} = $schedule->{$component};
            }
        }
    }

    /**
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @param  array<string, float>  $paid
     */
    private function allocate(Collection $schedules, float $amount, Carbon $date, string $excessTo, array &$paid): void
    {
        [$due, $later] = $schedules->partition(fn (RepaymentSchedule $schedule) => $schedule->due_date === null || $schedule->due_date->lte($date));
        $remaining = $amount;

        foreach (['interest', 'fees', 'penalty', 'principal'] as $component) {
            foreach ($due as $schedule) {
                $this->pay($schedule, $component, $remaining, $paid);
            }
        }

        if ($excessTo === self::REDUCE_PRINCIPAL) {
            foreach ($later as $schedule) {
                $earned = max(0, $schedule->interestEarnedBy($date) - $schedule->paid_interest);
                $this->pay($schedule, 'interest', $remaining, $paid, $earned);
            }
            $this->reducePrincipal($later->values(), $remaining, $date, $paid);

            return;
        }

        foreach ($later as $schedule) {
            foreach (['interest', 'fees', 'penalty', 'principal'] as $component) {
                $this->pay($schedule, $component, $remaining, $paid);
            }
        }
    }

    /**
     * Spread a prepayment over the coming installments in proportion. Dates and count
     * stay; interest not yet earned falls with the principal, for both interest methods.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @param  array<string, float>  $paid
     */
    private function reducePrincipal(Collection $schedules, float &$remaining, Carbon $date, array &$paid): void
    {
        $unpaid = $schedules->mapWithKeys(fn (RepaymentSchedule $schedule) => [$schedule->id => round($schedule->principal - $schedule->paid_principal, 2)]);
        $outstanding = round($unpaid->sum(), 2);
        $prepaid = min($remaining, $outstanding);

        if ($prepaid <= 0) {
            return;
        }

        $factor = ($outstanding - $prepaid) / $outstanding;
        $left = round($outstanding - $prepaid, 2);

        foreach ($schedules as $index => $schedule) {
            $isLast = $index === $schedules->count() - 1;
            $principal = $isLast ? $left : min($left, round($unpaid[$schedule->id] * $factor));
            $left = round($left - $principal, 2);

            $fixed = max($schedule->interestEarnedBy($date), (float) $schedule->paid_interest);
            $schedule->interest = round($fixed + ($schedule->interest - $fixed) * $factor);
            $schedule->principal = $schedule->paid_principal + $principal;
        }

        // The prepayment itself is shown on the next installment.
        $next = $schedules->first();
        $next->principal += $prepaid;
        $next->paid_principal += $prepaid;
        $paid['principal'] += $prepaid;
        $remaining = round($remaining - $prepaid, 2);
    }

    /** @param  array<string, float>  $paid */
    private function pay(RepaymentSchedule $schedule, string $component, float &$remaining, array &$paid, ?float $limit = null): void
    {
        $owed = max(0, round($schedule->{$component} - $schedule->{'paid_'.$component}, 2));
        $take = min($remaining, $owed, $limit ?? $owed);

        $schedule->{'paid_'.$component} = round($schedule->{'paid_'.$component} + $take, 2);
        $paid[$component] = round($paid[$component] + $take, 2);
        $remaining = round($remaining - $take, 2);
    }

    private function refreshTotals(RepaymentSchedule $schedule, Carbon $date): RepaymentSchedule
    {
        $schedule->total = $schedule->principal + $schedule->interest + $schedule->fees;
        $schedule->paid_total = $schedule->paid_principal + $schedule->paid_interest + $schedule->paid_fees + $schedule->paid_penalty;
        $schedule->balance = $schedule->unpaid();
        $schedule->status = $schedule->isFullyPaid() ? 'Paid' : ($schedule->paid_total > 0 ? 'Partially_Paid' : 'Pending');
        $schedule->paid_at = $schedule->isFullyPaid() ? ($schedule->paid_at ?? $date) : null;

        return $schedule;
    }

    /**
     * What reverse() needs to restore.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @return array<string, mixed>
     */
    private function state(Loan $loan, Collection $schedules): array
    {
        return [
            'status' => $loan->status,
            'closed_date' => $loan->closed_date?->toDateString(),
            'restructure_count' => (int) $loan->restructure_count,
            'schedules' => $schedules->mapWithKeys(fn (RepaymentSchedule $schedule) => [
                $schedule->id => Arr::only($schedule->getAttributes(), self::SCHEDULE_STATE),
            ])->all(),
        ];
    }

    /** @param  array{user_id?: int|null, username?: string}  $actor */
    private function audit(Loan $loan, string $action, string $summary, array $actor): void
    {
        AuditLog::create([
            'user_id' => $actor['user_id'] ?? null,
            'username' => $actor['username'] ?? (Auth::user()?->username ?? 'system'),
            'action' => $action,
            'entity_type' => 'Loan',
            'entity_id' => $loan->id,
            'entity_code' => $loan->loan_no,
            'summary' => $summary,
            'institution_id' => $loan->institution_id,
        ]);
    }
}
