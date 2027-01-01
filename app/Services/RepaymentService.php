<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientRefund;
use App\Models\InsuranceClaim;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanPause;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Support\ApiShape;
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
        'principal', 'interest', 'interest_brought', 'fees', 'penalty', 'total', 'paid_principal', 'paid_interest',
        'paid_fees', 'paid_penalty', 'paid_total', 'balance', 'status', 'paid_at', 'penalty_accrued_to', 'due_date', 'start_date',
    ];

    /** What a payment settles first, as reg. 42 asks. A product may set another order. */
    public const PARTS = ['interest', 'fees', 'penalty', 'principal'];

    /** From this many days late the order for bad loans applies. */
    private const BAD_AFTER = 90;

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

        return ceil(max(0, $this->owedToClose($loan, $schedules, $date)));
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
            $links = ['reference' => self::newReference($loan->institution_id, $links['reference'] ?? null)] + $links;

            // Money that came in before a payment already recorded is counted on its own day, and the later ones are counted again after it.
            // A loan cleared by a new one closes with everything already on it.
            $later = $method === JournalPoster::TOP_UP ? collect() : $this->recordedAhead($loan, $date);
            $loan = $this->rewind($loan, $later->first());

            $counted = $this->count($loan, $amount, $date, $excessTo, $allowExcess);

            $repayment = LoanRepayment::create([
                'loan_id' => $loan->id,
                'payment_no' => 'RCP-'.str_pad((LoanRepayment::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'payment_date' => $date->toDateString(),
                'amount' => $amount,
                ...$counted['columns'],
                'payment_method' => $method,
                'notes' => $notes,
                'fx_rate' => $loan->isForeign() ? $loan->fx_rate : null,
                ...$links,
                'created_by' => $createdBy,
            ]);

            $this->journals->post($this->journals->repayment($loan, $repayment, $counted['excess']));
            $this->countAgain($loan, $later->sortBy([fn ($a, $b) => $this->happenedOn($a) <=> $this->happenedOn($b), fn ($a, $b) => $a->sequence <=> $b->sequence]), $createdBy);

            $this->audit($loan, 'REPAY', 'Repayment '.$repayment->payment_no.' TZS '.number_format($amount, 2).$this->recounted($later), $actor + ['user_id' => $createdBy]);
            app(Webhooks::class)->loan('loan.repaid', $loan, ['payment' => ApiShape::payment($repayment)]);

            return $repayment;
        });
    }

    /**
     * The number on a slip or phone message as it is kept, once it is sure that the money was not recorded before,
     * on a running loan or on a written-off one.
     *
     * @throws \DomainException
     */
    public static function newReference(int $institutionId, ?string $reference): ?string
    {
        $reference = mb_strtoupper(trim((string) $reference));
        if ($reference === '') {
            return null;
        }
        $loans = Loan::withoutGlobalScopes()->where('institution_id', $institutionId)->select('id');
        $known = LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->where('reference', $reference)->whereIn('loan_id', $loans)->first()
            ?? LoanRecovery::withoutGlobalScopes()->whereNull('reversed_at')->where('reference', $reference)->where('institution_id', $institutionId)->first();
        if ($known) {
            $loan = Loan::withoutGlobalScopes()->whereKey($known->loan_id)->value('loan_no');
            throw new \DomainException("Reference {$reference} was already recorded: ".($known->payment_no ?? $known->receipt_no).' of TZS '.number_format((float) $known->amount)." on {$loan}.");
        }

        return $reference;
    }

    /**
     * Undo a repayment recorded by mistake. The loan goes back to what it was before it, and
     * whatever was recorded after it is counted again in the same order, so a mistake found
     * late does not mean undoing the good payments by hand. The idea is Apache Fineract's.
     *
     * @param  bool  $withTopUp  The loan that cleared this one is itself being taken back.
     */
    public function reverse(LoanRepayment $repayment, string $reason, int $userId, bool $withTopUp = false): void
    {
        DB::transaction(function () use ($repayment, $reason, $userId, $withTopUp) {
            $loan = Loan::withoutGlobalScopes()->whereKey($repayment->loan_id)->lockForUpdate()->firstOrFail();
            $repayment->refresh();

            if ($repayment->reversed_at) {
                throw new \DomainException('This payment has already been reversed.');
            }
            if (LoanAdjustment::withoutGlobalScopes()->standing()->where('loan_repayment_id', $repayment->id)->exists()) {
                throw new \DomainException('The bank already took money of this payment back. Undo that first.');
            }
            $events = $this->events($loan, $repayment->sequence);
            if ($problem = $this->obstacle($loan, $withTopUp ? $events->reject(fn ($event) => $event->is($repayment)) : $events)) {
                throw new \DomainException($problem);
            }

            $loan = $this->rewind($loan, $repayment);
            $repayment->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);

            if ($repayment->savingsTransaction) {
                app(SavingsService::class)->returnLoanPayment($repayment->savingsTransaction, $reason, $userId);
            }

            InsuranceClaim::withoutGlobalScopes()->where('repayment_id', $repayment->id)
                ->update(['status' => 'Approved', 'repayment_id' => null, 'amount_paid' => null, 'paid_on' => null]);

            if ($journal = $this->journals->repaymentReversed($loan, $repayment, $reason, $userId)) {
                $this->journals->post($journal);
            }
            $later = $events->reject(fn ($event) => $event->is($repayment));
            $this->countAgain($loan, $later, $userId);
            if (app(ClientRefunds::class)->owed($loan) < 0 || ClientRefund::withoutGlobalScopes()->whereNull('reversed_at')->where('loan_id', $loan->id)->where(fn ($query) => $query->where('from_deposit', true)->orWhere('from_insurance', true))->exists()) {
                throw new \DomainException('Money was already given back to the borrower of this loan. Reverse that first.');
            }

            $this->audit($loan, 'REVERSE', 'Reversed '.$repayment->payment_no.' TZS '.number_format((float) $repayment->amount, 2).': '.$reason.$this->recounted($later), ['user_id' => $userId]);
            app(Webhooks::class)->loan('loan.payment_reversed', $loan, ['payment' => ApiShape::payment($repayment)]);
        });
    }

    /** Give the borrower a time with nothing to pay. */
    public function pause(LoanPause $pause, int $userId): LoanPause
    {
        return DB::transaction(function () use ($pause, $userId): LoanPause {
            $loan = Loan::withoutGlobalScopes()->whereKey($pause->loan_id)->lockForUpdate()->firstOrFail();
            if (! in_array($loan->status, ['Disbursed', 'Active'], true)) {
                throw new \DomainException("Loan {$loan->loan_no} is not running.");
            }
            $moves = $this->schedules($loan)->contains(fn (RepaymentSchedule $schedule) => $this->isMovedBy($pause, $schedule));
            if (! $moves) {
                throw new \DomainException("Loan {$loan->loan_no} has no installment due on or after {$pause->starts_on->format('d M Y')}.");
            }

            $pause->fill(['institution_id' => $loan->institution_id, 'created_by' => $userId]);
            $this->applyPause($loan, $pause);
            $this->audit($loan, 'PAUSE', 'Payments paused for '.$pause->describe().', '.($pause->interest === LoanPause::FREE ? 'no interest for that time' : 'TZS '.number_format((float) $pause->interest_added).' interest for that time').': '.$pause->reason, ['user_id' => $userId]);
            app(Webhooks::class)->loan('loan.paused', $loan, ['pause' => ['starts_on' => $pause->starts_on->toDateString(), 'ends_on' => $pause->endsOn()->toDateString(), 'interest' => $pause->interest]]);

            return $pause;
        });
    }

    /** Take a pause back. Payments made since are counted again on the old dates. */
    public function cancelPause(LoanPause $pause, int $userId): void
    {
        DB::transaction(function () use ($pause, $userId): void {
            $loan = Loan::withoutGlobalScopes()->whereKey($pause->loan_id)->lockForUpdate()->firstOrFail();
            $pause->refresh();
            if ($pause->cancelled_at) {
                throw new \DomainException('This pause was already taken back.');
            }
            $events = $this->events($loan, $pause->sequence);
            if ($problem = $this->obstacle($loan, $events)) {
                throw new \DomainException($problem);
            }

            $loan = $this->rewind($loan, $pause);
            $pause->update(['cancelled_at' => now(), 'cancelled_by' => $userId]);
            $later = $events->reject(fn ($event) => $event->is($pause));
            $this->countAgain($loan, $later, $userId);
            $this->audit($loan, 'PAUSE_CANCEL', 'Pause taken back: '.$pause->describe().$this->recounted($later), ['user_id' => $userId]);
        });
    }

    /** Records a waiver, shared-out arrears, a further payout or another change on a running loan. */
    public function adjust(Loan $loan, LoanAdjustment $change, int $userId): LoanAdjustment
    {
        return DB::transaction(function () use ($loan, $change, $userId): LoanAdjustment {
            $loan = Loan::withoutGlobalScopes()->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $reopens = $change->kind === LoanAdjustment::CHARGEBACK && $loan->status === 'Paid';
            if (! $reopens && ! in_array($loan->status, ['Disbursed', 'Active'], true)) {
                throw new \DomainException("Loan {$loan->loan_no} is not running.");
            }
            if ($this->schedules($loan)->isEmpty()) {
                throw new \DomainException('This loan has no installments.');
            }
            $last = $this->events($loan)->map(fn ($event) => $this->happenedOn($event))->max();
            if ($last?->gt($change->happened_on)) {
                throw new \DomainException('Something was already recorded on this loan on '.$last->format('d M Y').'. Use that day or a later one.');
            }

            if ($change->kind === LoanAdjustment::CHARGEBACK && $loan->transfers()->withoutGlobalScopes()->whereNotNull('sale_adjustment_id')->whereNull('return_adjustment_id')->first()?->saleAdjustment->sequence > $change->repayment?->sequence) {
                throw new \DomainException('This payment came in before the loan was sold, so the investor does not carry it. Buy the loan back first.');
            }

            $change->fill(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'created_by' => $userId]);
            $this->applyChange($loan, $change);
            $this->journals->post($this->journals->loanAdjustment($loan, $change));
            $this->audit($loan, 'ADJUST', $change->describe().': '.$change->reason, ['user_id' => $userId]);

            return $change;
        });
    }

    /**
     * Brings a loan in another currency to a new rate, on the day of that rate. What was recorded since is counted again after it.
     *
     * @throws \DomainException when that can no longer be done on that day
     */
    public function restate(Loan $loan, float $rate, Carbon $day, ?int $userId): void
    {
        DB::transaction(function () use ($loan, $rate, $day, $userId): void {
            $loan = Loan::withoutGlobalScopes()->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if (! in_array($loan->status, ['Disbursed', 'Active'], true) || $this->schedules($loan)->isEmpty()) {
                throw new \DomainException("Loan {$loan->loan_no} has no installments to restate.");
            }
            $day = $day->copy()->startOfDay();
            $events = $this->events($loan);
            $same = $events->first(fn ($event) => $event instanceof LoanAdjustment && $event->kind === LoanAdjustment::RESTATE && $event->happened_on->isSameDay($day));
            // The rate of a day counts before what happened on that day.
            $from = $same ?? $events->first(fn ($event) => $this->happenedOn($event)->gte($day));
            $later = $from ? $events->where('sequence', '>=', $from->sequence)->values() : collect();
            if ($problem = $this->obstacle($loan, $later)) {
                if (! $later->every(fn ($event) => $this->happenedOn($event)->isSameDay($day))) {
                    throw new \DomainException($problem);
                }
                // Sold or restructured today: the rate counts after it.
                [$same, $from, $later] = [null, null, collect()];
            }
            $loan = $this->rewind($loan, $from);
            if ($same) {
                $same->fx_rate = $rate;
                $this->countAgain($loan, $later, $userId);

                return;
            }
            if (abs((float) $loan->fx_rate - $rate) < 0.0000005) {
                $this->countAgain($loan, $later, $userId);

                return;
            }
            $change = new LoanAdjustment(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'kind' => LoanAdjustment::RESTATE, 'happened_on' => $day->toDateString(), 'amount' => 0, 'fx_rate' => $rate, 'reason' => 'The rate of the day', 'created_by' => $userId]);
            $this->applyChange($loan, $change);
            $this->journals->post($this->journals->loanRestated($loan, $change, $userId), again: true);
            $this->countAgain($loan, $later, $userId);
        });
    }

    /** Takes a change back. Payments made since are counted again as if it never was. */
    public function cancelAdjustment(LoanAdjustment $change, string $reason, int $userId): void
    {
        DB::transaction(function () use ($change, $reason, $userId): void {
            $loan = Loan::withoutGlobalScopes()->whereKey($change->loan_id)->lockForUpdate()->firstOrFail();
            $change->refresh();
            if ($change->cancelled_at) {
                throw new \DomainException('This was already taken back.');
            }
            $events = $this->events($loan, $change->sequence);
            if ($problem = $this->obstacle($loan, $events)) {
                throw new \DomainException($problem);
            }

            $loan = $this->rewind($loan, $change);
            $change->update(['cancelled_at' => now(), 'cancelled_by' => $userId]);
            if ($change->kind === LoanAdjustment::RESTATE) {
                $change->principal_change = 0;
                $this->journals->post($this->journals->loanRestated($loan, $change, $userId), again: true);
                $change->discardChanges();
            }
            if ($journal = $this->journals->existing('loan_adjustment', $change->id)) {
                $this->journals->post($this->journals->reversal($journal, 'loan_adjustment_reversal', $change->id, $reason, $userId));
            }
            $later = $events->reject(fn ($event) => $event->is($change));
            $this->countAgain($loan, $later, $userId);
            $this->audit($loan, 'ADJUST_CANCEL', 'Taken back: '.$change->describe().': '.$reason.$this->recounted($later), ['user_id' => $userId]);
        });
    }

    private function applyChange(Loan $loan, LoanAdjustment $change): void
    {
        $schedules = $this->schedules($loan);
        $change->state_before = [...$this->state($loan, $schedules), 'loan' => [
            ...$loan->only(['is_restructured', 'classification', 'disbursed_amount', 'interest_rate']), 'restructured_at' => $loan->restructured_at?->toDateString(), 'maturity_date' => $loan->maturity_date?->toDateString(),
            ...($loan->isForeign() ? $loan->only(['fx_rate', 'installment_fee', 'penalty_rate']) : []),
        ]];
        $change->sequence = $this->nextSequence($loan);
        $date = $change->happened_on->copy()->startOfDay();
        $schedules->each(fn (RepaymentSchedule $schedule) => $this->accruePenalty($loan, $schedule, $date));

        $schedules = app(LoanAdjustments::class)->apply($loan, $change, $schedules);
        $schedules->each(fn (RepaymentSchedule $schedule) => $this->refreshTotals($schedule, $date)->save());
        $change->save();

        $isCleared = $schedules->every(fn (RepaymentSchedule $schedule) => $schedule->isFullyPaid() && $schedule->penalty <= $schedule->paid_penalty);
        $loan->update([
            'maturity_date' => $schedules->max('due_date')?->toDateString(),
            ...($change->kind === LoanAdjustment::PAYOUT ? ['disbursed_amount' => (float) $loan->disbursed_amount + (float) $change->amount] : []),
            ...($change->kind === LoanAdjustment::RATE ? ['interest_rate' => $change->rate] : []),
            ...($change->kind === LoanAdjustment::RESTATE ? $this->restated($loan, (float) $change->fx_rate) : []),
            ...($change->distress ? ['is_restructured' => true, 'restructured_at' => $date->toDateString(), 'classification' => app(LoanClasses::class)->afterNewTerms($loan)] : []),
            ...($isCleared ? ['status' => 'Paid', 'closed_date' => $date->toDateString()] : ['closed_date' => null, 'status' => $loan->status === 'Paid' ? 'Disbursed' : $loan->status]),
        ]);
    }

    /** @return array<string, float> Charges of a fixed amount move with the rate too. */
    private function restated(Loan $loan, float $rate): array
    {
        $factor = $rate / (float) $loan->fx_rate;

        return ['fx_rate' => $rate, 'installment_fee' => round((float) $loan->installment_fee * $factor, 2), ...($loan->penalty_type === 'flat' ? ['penalty_rate' => round((float) $loan->penalty_rate * $factor, 4)] : [])];
    }

    /**
     * Counts money on the installments and saves them.
     *
     * @return array{columns: array<string, mixed>, excess: float} What belongs on the payment, and money above what was owed.
     */
    private function count(Loan $loan, float $amount, Carbon $date, string $excessTo, bool $allowExcess): array
    {
        $schedules = $this->schedules($loan);
        $before = $this->state($loan, $schedules);
        $schedules->each(fn (RepaymentSchedule $schedule) => $this->accruePenalty($loan, $schedule, $date));

        $owed = $schedules->isEmpty() ? $loan->outstandingBalance : $this->owedToClose($loan, $schedules, $date);

        if (! $allowExcess && $amount > ceil(max(0, $owed))) {
            throw new \DomainException('Payment exceeds the amount owed (TZS '.number_format(ceil(max(0, $owed))).').');
        }

        $closes = $amount >= $owed;
        $paid = ['principal' => 0.0, 'interest' => 0.0, 'fees' => 0.0, 'penalty' => 0.0];

        if ($schedules->isEmpty()) {
            $paid['principal'] = min($amount, $owed);
        } elseif ($closes) {
            $this->settle($loan, $schedules, $date, $paid);
        } else {
            $this->allocate($loan, $schedules, $amount, $date, $excessTo, $paid);
        }

        $schedules->each(fn (RepaymentSchedule $schedule) => $this->refreshTotals($schedule, $date)->save());

        if ($closes) {
            $loan->update(['status' => 'Paid', 'closed_date' => $date->toDateString()]);
        }

        return [
            'columns' => [
                ...$paid, 'excess_to' => $excessTo, 'state_before' => $before, 'sequence' => $this->nextSequence($loan),
                'partner_principal' => $loan->partnerPrincipal($paid['principal']), 'partner_interest' => $loan->partnerInterest($paid['interest']),
                'partner_fees' => round($loan->partnerFees($paid['fees']) + $loan->partnerFees($paid['penalty']), 2),
            ],
            'excess' => round($amount - array_sum($paid), 2),
        ];
    }

    /** Moves the installments that fall due from the first day of the pause on, and adds its interest to them in equal parts. */
    private function applyPause(Loan $loan, LoanPause $pause): void
    {
        $schedules = $this->schedules($loan);
        $pause->state_before = [...$this->state($loan, $schedules), 'loan' => $loan->only(['is_restructured', 'classification']) + ['restructured_at' => $loan->restructured_at?->toDateString(), 'maturity_date' => $loan->maturity_date?->toDateString()]];
        $pause->sequence = $this->nextSequence($loan);
        $moved = $schedules->filter(fn (RepaymentSchedule $schedule) => $this->isMovedBy($pause, $schedule))->values();

        $pause->interest_added = $pause->interest === LoanPause::CHARGED && $moved->isNotEmpty() ? $this->interestDuring($loan, $pause, $schedules) : 0;
        $left = (float) $pause->interest_added;
        foreach ($moved as $index => $schedule) {
            $part = $index === $moved->count() - 1 ? $left : round($left / ($moved->count() - $index));
            $left = round($left - $part, 2);

            // An installment whose time had begun keeps its first day; the others start later too.
            if ($schedule->start_date?->gte($pause->starts_on)) {
                $schedule->start_date = $pause->move($schedule->start_date);
            }
            $schedule->due_date = $pause->move($schedule->due_date);
            $schedule->interest = (float) $schedule->interest + $part;
            // Late charges since the pause began were for days that are no longer late.
            $schedule->penalty = $schedule->paid_penalty;
            $schedule->penalty_accrued_to = null;
            $this->refreshTotals($schedule, $pause->starts_on)->save();
        }
        $pause->save();

        $loan->update([
            'maturity_date' => $schedules->max('due_date')?->toDateString(),
            ...($pause->distress ? ['is_restructured' => true, 'restructured_at' => $pause->starts_on->toDateString(), 'classification' => app(LoanClasses::class)->afterNewTerms($loan)] : []),
        ]);
    }

    private function isMovedBy(LoanPause $pause, RepaymentSchedule $schedule): bool
    {
        return ! $schedule->isFullyPaid() && $schedule->due_date?->gte($pause->starts_on);
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function interestDuring(Loan $loan, LoanPause $pause, Collection $schedules): float
    {
        $perYear = app(LoanScheduleCalculator::class)->nominalAnnualRate($loan->terms()) / 100;
        $principal = $schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal);

        return round($principal * $perYear * $pause->length / ['days' => 365, 'weeks' => 52, 'months' => 12][$pause->unit]);
    }

    /**
     * Payments and pauses counted on the loan from one point on, in the order they were counted.
     *
     * @return Collection<int, LoanRepayment|LoanPause|LoanAdjustment>
     */
    private function events(Loan $loan, int $from = 0): Collection
    {
        return LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->where('loan_id', $loan->id)->where('sequence', '>=', $from)->get()
            ->toBase()->merge(LoanPause::withoutGlobalScopes()->standing()->where('loan_id', $loan->id)->where('sequence', '>=', $from)->get())
            ->merge(LoanAdjustment::withoutGlobalScopes()->standing()->where('loan_id', $loan->id)->where('sequence', '>=', $from)->get())
            ->sortBy('sequence')->values()->each(fn ($event) => $event instanceof LoanRepayment && ! $event->excess_to && $event->state_before ? $event->excess_to = $this->guessExcess($event) : null);
    }

    /**
     * What has to be counted again when money of an earlier day comes in: everything from the first
     * event of a later day on. Nothing when that can no longer be undone; the money then counts after it.
     *
     * @return Collection<int, LoanRepayment|LoanPause|LoanAdjustment>
     */
    private function recordedAhead(Loan $loan, Carbon $date): Collection
    {
        $events = $this->events($loan);
        $first = $events->first(fn ($event) => $this->happenedOn($event)->gt($date));
        $later = $first ? $events->where('sequence', '>=', $first->sequence)->values() : collect();

        return $later->isEmpty() || $this->obstacle($loan, $later) ? collect() : $later;
    }

    private function happenedOn(LoanRepayment|LoanPause|LoanAdjustment $event): Carbon
    {
        return match (true) {
            $event instanceof LoanPause => $event->starts_on,
            $event instanceof LoanAdjustment => $event->happened_on,
            default => $event->payment_date,
        };
    }

    /**
     * Why the loan cannot go back to before the first of these events, if it cannot.
     *
     * @param  Collection<int, LoanRepayment|LoanPause|LoanAdjustment>  $events
     */
    private function obstacle(Loan $loan, Collection $events): ?string
    {
        if ($events->contains(fn ($event) => $event instanceof LoanRepayment && $event->payment_method === JournalPoster::TOP_UP)) {
            return 'This loan was cleared by a new loan, so its payments stand as long as that loan does.';
        }
        if ($events->contains(fn ($event) => $event instanceof LoanAdjustment && in_array($event->kind, LoanAdjustment::OWNER_CHANGES, true))) {
            return 'The loan was sold or bought back after this, at a price that counted on it, so it cannot be undone.';
        }
        if ($events->contains(fn ($event) => ! $event->state_before)) {
            return 'This payment, or one after it, was recorded before reversals were supported and cannot be undone automatically.';
        }
        if ($loan->status === 'Written_Off' || ($events->isNotEmpty() && (int) $loan->restructure_count !== $events->first()->state_before['restructure_count'])) {
            return 'The loan was restructured or written off after this payment, so it cannot be reversed.';
        }

        return null;
    }

    /** Puts the loan back to what it was just before an event. */
    private function rewind(Loan $loan, LoanRepayment|LoanPause|LoanAdjustment|null $event): Loan
    {
        if (! $event) {
            return $loan;
        }
        foreach ($this->events($loan, $event->sequence)->reverse() as $one) {
            foreach ($one->state_before['schedules'] as $id => $values) {
                RepaymentSchedule::withoutGlobalScopes()->findOrFail($id)->forceFill($values)->save();
            }
            if ($one instanceof LoanAdjustment) {
                // Installments that this change added.
                RepaymentSchedule::withoutGlobalScopes()->where('loan_id', $loan->id)->whereNotIn('id', array_keys($one->state_before['schedules']))->delete();
            }
            $loan->update([...($one->state_before['loan'] ?? []), 'status' => $one->state_before['status'], 'closed_date' => $one->state_before['closed_date']]);
        }

        return $loan->refresh();
    }

    /**
     * Counts payments and pauses once more on a loan that changed before them. The receipts stay as
     * they are; only how each payment is split can change, and the books get just that difference.
     *
     * @param  iterable<LoanRepayment|LoanPause|LoanAdjustment>  $events
     */
    private function countAgain(Loan $loan, iterable $events, ?int $userId): void
    {
        foreach ($events as $event) {
            if ($event instanceof LoanPause) {
                $this->applyPause($loan, $event);

                continue;
            }
            if ($event instanceof LoanAdjustment) {
                $this->applyAgain($loan, $event);
                if ($event->kind === LoanAdjustment::RESTATE) {
                    $this->journals->post($this->journals->loanRestated($loan, $event, $userId), again: true);
                }

                continue;
            }

            // A payment that was more than owed the first time may be so again.
            $over = (float) $event->amount - $event->principal - $event->interest - $event->fees - $event->penalty >= 1;
            try {
                $counted = $this->count($loan, (float) $event->amount, $event->payment_date->copy(), $event->excess_to ?? self::ADVANCE, $over);
            } catch (\DomainException $e) {
                throw new \DomainException("Payment {$event->payment_no} of {$event->payment_date->format('d M Y')} would then be more than the loan owes. {$e->getMessage()}");
            }
            $event->update($counted['columns']);
            if ($journal = $this->journals->repaymentChanged($loan, $event, $counted['excess'], $userId)) {
                $this->journals->post($journal, again: true);
            }
        }
    }

    private function applyAgain(Loan $loan, LoanAdjustment $change): void
    {
        try {
            $this->applyChange($loan, $change);
        } catch (\DomainException $e) {
            throw new \DomainException('The change of '.$change->happened_on->format('d M Y').' ('.$change->describe().') would no longer fit. Take it back first. '.$e->getMessage());
        }
    }

    /** Older payments did not write down what their extra money did. Coming installments that got smaller, on a loan still open, show it. */
    private function guessExcess(LoanRepayment $repayment): string
    {
        $after = LoanRepayment::withoutGlobalScopes()->where('loan_id', $repayment->loan_id)->where('id', '>', $repayment->id)->orderBy('id')->first()?->state_before['schedules']
            ?? RepaymentSchedule::withoutGlobalScopes()->where('loan_id', $repayment->loan_id)->get()->keyBy('id')->map->getAttributes()->all();
        $smaller = collect($repayment->state_before['schedules'])->contains(fn (array $then, int $id) => isset($after[$id]) && $after[$id]['principal'] + $after[$id]['interest'] < $then['principal'] + $then['interest']);

        return $smaller && collect($after)->sum('balance') > 0 ? self::REDUCE_PRINCIPAL : self::ADVANCE;
    }

    private function nextSequence(Loan $loan): int
    {
        return 1 + max((int) LoanRepayment::withoutGlobalScopes()->where('loan_id', $loan->id)->max('sequence'), (int) LoanPause::withoutGlobalScopes()->where('loan_id', $loan->id)->max('sequence'),
            (int) LoanAdjustment::withoutGlobalScopes()->where('loan_id', $loan->id)->max('sequence'));
    }

    private function recounted(Collection $later): string
    {
        return $later->isEmpty() ? '' : '. Counted again after it: '.$later->map(fn ($event) => match (true) {
            $event instanceof LoanPause => 'pause',
            $event instanceof LoanAdjustment => strtolower(LoanAdjustment::NAMES[$event->kind]),
            default => $event->payment_no,
        })->implode(', ');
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
        // Nothing is added while a loan is frozen.
        $date = $loan->frozen_on ? $date->copy()->min($loan->frozen_on) : $date;

        if ($rate <= 0 || $schedule->isFullyPaid() || ! $schedule->due_date?->copy()->addDays((int) $loan->penalty_grace_days)->lt($date)) {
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
     * Principal, fees and penalties outstanding plus interest up to the date, and what the product
     * asks for clearing early. Negative when interest paid in advance exceeds everything else.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function owedToClose(Loan $loan, Collection $schedules, Carbon $date): float
    {
        $until = $this->earnsUntil($loan, $date);

        return round($schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal
            + $schedule->fees - $schedule->paid_fees
            + $schedule->penalty - $schedule->paid_penalty
            + $schedule->interestEarnedBy($until) - $schedule->paid_interest) + $this->earlyCharge($loan, $schedules, $date), 2);
    }

    /**
     * What is unpaid up to a day besides the principal: interest earned, fees, and late charges. Negative interest
     * was paid ahead of time. Fees that every coming installment has by itself are not counted; they are not owed yet.
     *
     * @return array{interest: float, fees: float, penalty: float}
     */
    public function owedBesidesPrincipal(Loan $loan, Carbon $date): array
    {
        $schedules = $this->schedules($loan);
        $schedules->each(fn (RepaymentSchedule $schedule) => $this->accruePenalty($loan, $schedule, $date));
        $terms = $loan->terms();
        $usual = fn (RepaymentSchedule $schedule): float => $schedule->due_date?->gt($date)
            ? round((float) ($terms['installment_fee'] ?? 0) + ($schedule->principal + $schedule->interest) * (float) ($terms['installment_fee_pct'] ?? 0) / 100) : 0.0;

        return [
            'interest' => round($schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->interestEarnedBy($this->earnsUntil($loan, $date)) - $schedule->paid_interest), 2),
            'fees' => round($schedules->sum(fn (RepaymentSchedule $schedule) => max(0, $schedule->fees - $schedule->paid_fees - $usual($schedule))), 2),
            'penalty' => round($schedules->sum(fn (RepaymentSchedule $schedule) => max(0, $schedule->penalty - $schedule->paid_penalty)), 2),
        ];
    }

    /** A frozen loan earns nothing after the day it was frozen. */
    private function earnsUntil(Loan $loan, Carbon $date): Carbon
    {
        return $loan->frozen_on ? $date->copy()->min($loan->frozen_on) : $date;
    }

    /**
     * What the product asks on principal that is cleared before it is due.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function earlyCharge(Loan $loan, Collection $schedules, Carbon $date): float
    {
        return round($schedules->filter(fn (RepaymentSchedule $schedule) => $schedule->due_date?->gt($date))->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal) * (float) $loan->prepay_pct / 100);
    }

    /**
     * Close every installment, dropping interest that has not been earned yet.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @param  array<string, float>  $paid
     */
    private function settle(Loan $loan, Collection $schedules, Carbon $date, array &$paid): void
    {
        if (($charge = $this->earlyCharge($loan, $schedules, $date)) > 0) {
            $schedules->first(fn (RepaymentSchedule $schedule) => $schedule->due_date->gt($date))->fees += $charge;
        }
        foreach ($schedules as $schedule) {
            $schedule->interest = $schedule->interestEarnedBy($this->earnsUntil($loan, $date));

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
    private function allocate(Loan $loan, Collection $schedules, float $amount, Carbon $date, string $excessTo, array &$paid): void
    {
        [$due, $later] = $schedules->partition(fn (RepaymentSchedule $schedule) => $schedule->due_date === null || $schedule->due_date->lte($date));
        $remaining = $amount;
        $order = $this->order($loan, $due, $date);

        foreach ($loan->pays_oldest_first ? $due->map(fn (RepaymentSchedule $schedule) => [$schedule]) : [$due] as $together) {
            foreach ($order as $component) {
                foreach ($together as $schedule) {
                    $this->pay($schedule, $component, $remaining, $paid);
                }
            }
        }

        if ($excessTo === self::REDUCE_PRINCIPAL) {
            foreach ($later as $schedule) {
                $earned = max(0, $schedule->interestEarnedBy($this->earnsUntil($loan, $date)) - $schedule->paid_interest);
                $this->pay($schedule, 'interest', $remaining, $paid, $earned);
            }
            if ((float) $loan->prepay_pct > 0 && $remaining > 0 && $later->isNotEmpty()) {
                $next = $later->first();
                $charge = round($remaining - $remaining / (1 + $loan->prepay_pct / 100));
                $next->fees += $charge;
                $this->pay($next, 'fees', $remaining, $paid, $charge);
            }
            $this->reducePrincipal($later->values(), $remaining, $date, $paid);

            return;
        }

        foreach ($later as $schedule) {
            foreach ($order as $component) {
                $this->pay($schedule, $component, $remaining, $paid);
            }
        }
    }

    /**
     * @param  Collection<int, RepaymentSchedule>  $due
     * @return list<string>
     */
    private function order(Loan $loan, Collection $due, Carbon $date): array
    {
        $oldest = $due->first(fn (RepaymentSchedule $schedule) => ! $schedule->isFullyPaid())?->due_date;
        $isBad = $oldest && $oldest->diffInDays($date) > self::BAD_AFTER;
        $order = ($isBad ? $loan->pay_order_late : null) ?? $loan->pay_order;

        return $order ? explode(',', $order) : self::PARTS;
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
