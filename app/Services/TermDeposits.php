<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\LoanGuarantee;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Fixed and recurring deposits: opening, contributions, interest on the way, and the end. */
class TermDeposits
{
    /** How far back a deposit may start: long enough for a slip that was found late. */
    public const DAYS_BACK = 7;

    public function __construct(private readonly JournalPoster $journals, private readonly SavingsService $savings, private readonly InterestTaxes $taxes, private readonly DepositLaw $law) {}

    /**
     * Terms of a deposit on a product. Without a product they are what staff agreed with the client.
     *
     * @return array<string, mixed>
     */
    public function terms(?SavingsProduct $product, float $amount, int $days, ?float $agreedRate): array
    {
        if (! $product) {
            if ($agreedRate === null) {
                throw new \DomainException('Choose a product or write the interest rate.');
            }

            return ['interest_rate' => $agreedRate];
        }
        $problem = match (true) {
            $amount < (float) $product->min_deposit => 'The smallest deposit on '.$product->name.' is TZS '.number_format((float) $product->min_deposit).'.',
            $product->min_days && $days < $product->min_days => $product->name.' needs at least '.$product->min_days.' days.',
            $product->max_days && $days > $product->max_days => $product->name.' allows at most '.$product->max_days.' days.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }

        return [
            'product_id' => $product->id, 'interest_rate' => $agreedRate ?? $product->rateFor($amount, $days), 'compounding' => $product->compounding ?? 'none',
            'early_cut' => $product->early_cut ?? 0, 'early_rate' => $product->early_rate ?? 'agreed',
            ...($product->type === 'recurring_deposit' ? ['grace_days' => (int) $product->grace_days, 'missed_fee' => (float) $product->missed_fee] : []),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function openFixed(array $data, int $userId): FixedDeposit
    {
        return DB::transaction(function () use ($data, $userId): FixedDeposit {
            $this->ensureOwnAccount($data);
            $this->ensureClientMayOpen((int) $data['client_id'], (int) $data['institution_id']);
            $start = Carbon::parse($data['start_date'] ?? today())->startOfDay();
            $isBroughtOver = ($data['payment_method'] ?? null) === JournalPoster::BROUGHT_OVER;
            if ($start->isFuture() || (! $isBroughtOver && $start->lt(today()->subDays(self::DAYS_BACK)))) {
                throw new \DomainException('A deposit starts today, or at most '.self::DAYS_BACK.' days ago.');
            }
            $data['payer_reference'] = SavingsReferences::take((int) $data['institution_id'], $data['payment_method'] ?? null, $data['payer_reference'] ?? null);
            $deposit = new FixedDeposit([
                ...$data, 'deposit_no' => $this->number(FixedDeposit::class, 'FD'), 'start_date' => $start->toDateString(), 'maturity_date' => $start->copy()->addDays((int) $data['tenor_days'])->toDateString(),
                'status' => 'Active', 'created_by' => $userId,
            ]);
            // Interest that is paid out on the way does not grow.
            if (($deposit->interest_every ?? 'end') !== 'end') {
                $deposit->compounding = 'none';
            }
            $this->expect($deposit);
            $deposit->save();
            if ($deposit->payment_method === JournalPoster::FROM_SAVINGS) {
                $this->savings->toDeposit($this->accountOf($deposit), (float) $deposit->principal_amount, $deposit->deposit_no, $userId);
            }
            $this->journals->post($this->journals->fixedDepositOpened($deposit));
            AuditLog::record('CREATE', $deposit, $deposit->deposit_no, 'Opened fixed deposit TZS '.number_format((float) $deposit->principal_amount, 2));

            return $deposit;
        });
    }

    /**
     * Pays a fixed deposit back. Without a product rule, staff may take a penalty from the interest of one closed early.
     *
     * @return float What the client gets.
     */
    public function closeFixed(FixedDeposit $deposit, string $paidInto, ?float $penalty, int $userId, ?string $reference = null): float
    {
        return DB::transaction(function () use ($deposit, $paidInto, $penalty, $userId, $reference): float {
            $deposit = $this->lockOpen($deposit);
            $this->ensureOwnerLives($deposit, $paidInto);
            if ($paidInto !== JournalPoster::FROM_SAVINGS && ($behind = $deposit->guaranteed()) > 0) {
                throw new \DomainException('TZS '.number_format($behind).' of this deposit stands behind a loan. Close it into the savings of the client, where it stays held.');
            }
            $full = $deposit->interestEarnedBy(today());
            $given = $deposit->early_cut !== null ? $deposit->interestIfClosedOn(today()) : round($full - min($full, (float) $penalty), 2);
            // Below zero when more was already paid out on the way than an early end allows.
            $rest = round($given - (float) $deposit->interest_paid_out, 2);
            $tax = $this->taxes->on($deposit->client, $rest);
            $deposit->update([
                'status' => 'Closed', 'closed_date' => today()->toDateString(), 'early_close_penalty' => $full - $given, 'interest_paid' => $given, 'tax_withheld' => (float) $deposit->tax_withheld + $tax, 'paid_into' => $paidInto,
                'paid_reference' => SavingsReferences::take((int) $deposit->institution_id, $paidInto, $reference),
            ]);
            $pays = round((float) $deposit->principal_amount + $rest - $tax, 2);
            $this->journals->post($this->journals->fixedDepositClosed($deposit, $rest, $tax));
            $this->note($deposit, $rest, $tax);
            if ($paidInto === JournalPoster::FROM_SAVINGS) {
                $this->savings->fromDeposit($this->accountOf($deposit), $pays, 'Deposit '.$deposit->deposit_no.' ended', $userId);
                $this->holdInstead($deposit, ['savings_account_id' => $deposit->savings_account_id, 'fixed_deposit_id' => null]);
            }
            AuditLog::record('CLOSE', $deposit, $deposit->deposit_no, 'Closed fixed deposit, interest paid TZS '.number_format($given, 2).($tax > 0 ? ', tax TZS '.number_format($tax) : ''));

            return $pays;
        });
    }

    /** Takes back a deposit that was opened by mistake, as long as it has given nothing yet. The money goes back where it came from. */
    public function cancelFixed(FixedDeposit $deposit, string $reason, int $userId): void
    {
        DB::transaction(function () use ($deposit, $reason, $userId): void {
            $deposit = $this->lockOpen($deposit);
            if ($deposit->status !== 'Active' || $deposit->renewed_from_id || (float) $deposit->interest_paid_out > 0) {
                throw new \DomainException('This deposit has already ended, started again or given interest. Close it instead.');
            }
            if ($deposit->guaranteed() > 0) {
                throw new \DomainException('This deposit stands behind a loan. Release it on the loan first.');
            }
            if ($deposit->payment_method === JournalPoster::FROM_SAVINGS) {
                $this->savings->fromDeposit($this->accountOf($deposit), (float) $deposit->principal_amount, 'Deposit '.$deposit->deposit_no.' cancelled', $userId);
            }
            $this->journals->undo('fixed_deposit_open', $deposit->id, $reason, $userId);
            $deposit->update(['status' => 'Cancelled', 'closed_date' => today()->toDateString(), 'cancel_reason' => $reason, 'expected_interest' => 0]);
            AuditLog::record('REVERSE', $deposit, $deposit->deposit_no, 'Cancelled fixed deposit of TZS '.number_format((float) $deposit->principal_amount).': '.$reason);
        });
    }

    /** Takes back the last contribution, typed by mistake. */
    public function undoContribution(RecurringDeposit $deposit, string $reason, int $userId): float
    {
        return DB::transaction(function () use ($deposit, $reason, $userId): float {
            $deposit = $this->lockOpen($deposit);
            $last = $deposit->installments()->where('status', 'Paid')->orderByDesc('installment_no')->first();
            if (! $last) {
                throw new \DomainException('Nothing has been paid into this deposit.');
            }
            $amount = (float) $last->amount;
            if ($last->payment_method === JournalPoster::FROM_SAVINGS) {
                $this->savings->fromDeposit($this->accountOf($deposit), $amount + (float) $last->late_fee, 'Contribution '.$last->installment_no.' of '.$deposit->deposit_no.' taken back', $userId);
            }
            $this->journals->undo('recurring_deposit_payment', $last->id, $reason, $userId);
            $last->update(['status' => $last->due_date->lt(today()) ? 'Late' : 'Pending', 'paid_date' => null, 'payment_method' => null, 'payer_reference' => null, 'late_fee' => 0]);
            $deposit->update(['paid_installments' => max(0, $deposit->paid_installments - 1), 'balance' => (float) $deposit->balance - $amount, 'status' => $deposit->maturity_date->gt(today()) ? 'Active' : $deposit->status]);
            AuditLog::record('REVERSE', $deposit, $deposit->deposit_no, 'Took back contribution '.$last->installment_no.' of TZS '.number_format($amount).': '.$reason);

            return $amount;
        });
    }

    /** Runs the last day of a fixed deposit, as the client chose. */
    public function mature(FixedDeposit $deposit): void
    {
        DB::transaction(function () use ($deposit): void {
            $deposit = FixedDeposit::withoutGlobalScopes()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if ($deposit->status !== 'Active') {
                return;
            }
            // What a client who died wanted done no longer counts: the heirs decide.
            if ($deposit->client()->withoutGlobalScopes()->value('died_on')) {
                $deposit->update(['status' => 'Matured']);

                return;
            }
            match (true) {
                $deposit->at_maturity === 'savings' && $deposit->savings_account_id !== null => $this->closeFixed($deposit, JournalPoster::FROM_SAVINGS, null, (int) $deposit->created_by),
                $deposit->at_maturity === 'renew', $deposit->at_maturity === 'renew_principal' && $deposit->savings_account_id !== null => $this->renew($deposit),
                default => $deposit->update(['status' => 'Matured']),
            };
        });
    }

    /**
     * What stood behind loans follows the money to where it went.
     *
     * @param  array<string, int|null>  $place
     */
    private function holdInstead(FixedDeposit $deposit, array $place): void
    {
        LoanGuarantee::withoutGlobalScopes()->whereKey(LoanGuarantee::withoutGlobalScopes()->where('fixed_deposit_id', $deposit->id)->standing()->pluck('id'))->update($place);
    }

    /** What the client would get if the deposit ended today. */
    public function worthToday(FixedDeposit $deposit): float
    {
        $rest = round($deposit->interestIfClosedOn(today()) - (float) $deposit->interest_paid_out, 2);

        return round((float) $deposit->principal_amount + $rest - $this->taxes->on($deposit->client, $rest), 2);
    }

    /** The same terms start again on the maturity date. Interest is added to the principal or goes to savings. */
    private function renew(FixedDeposit $deposit): void
    {
        $interest = $deposit->interestEarnedBy($deposit->maturity_date);
        $rest = round($interest - (float) $deposit->interest_paid_out, 2);
        $tax = $this->taxes->on($deposit->client, $rest);
        $toSavings = $deposit->at_maturity === 'renew_principal';
        $deposit->update(['status' => 'Renewed', 'closed_date' => $deposit->maturity_date->toDateString(), 'interest_paid' => $interest, 'tax_withheld' => (float) $deposit->tax_withheld + $tax]);

        $renewal = $deposit->replicate(['closed_date', 'interest_paid', 'early_close_penalty', 'tax_withheld', 'interest_paid_out', 'interest_paid_until', 'paid_into', 'told_on', 'paid_reference', 'payer_reference']);
        $renewal->fill([
            'deposit_no' => $this->number(FixedDeposit::class, 'FD'), 'principal_amount' => round($deposit->principal_amount + ($toSavings ? 0 : $rest - $tax), 2),
            'start_date' => $deposit->maturity_date->toDateString(), 'maturity_date' => $deposit->maturity_date->copy()->addDays($deposit->tenor_days)->toDateString(),
            'status' => 'Active', 'renewed_from_id' => $deposit->id,
        ]);
        $this->expect($renewal);
        $renewal->save();
        $this->holdInstead($deposit, ['fixed_deposit_id' => $renewal->id]);

        $this->journals->post($this->journals->fixedDepositRenewed($deposit, $rest, $tax, $toSavings));
        $this->note($deposit, $rest, $tax);
        if ($toSavings && $rest - $tax > 0) {
            $this->savings->fromDeposit($this->accountOf($deposit), $rest - $tax, 'Interest of deposit '.$deposit->deposit_no, (int) $deposit->created_by);
        }
    }

    /** Pays interest of the whole months that have passed into the client's savings. */
    public function payInterest(FixedDeposit $deposit, Carbon $date): void
    {
        DB::transaction(function () use ($deposit, $date): void {
            $deposit = FixedDeposit::withoutGlobalScopes()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            $months = ['month' => 1, 'quarter' => 3][$deposit->interest_every] ?? 0;
            if ($deposit->status !== 'Active' || ! $months || ! $deposit->savings_account_id) {
                return;
            }
            $until = null;
            for ($count = 1; ($day = $deposit->start_date->copy()->addMonthsNoOverflow($months * $count))->lte($date) && $day->lt($deposit->maturity_date); $count++) {
                $until = $day;
            }
            if (! $until || $deposit->interest_paid_until?->gte($until)) {
                return;
            }
            $interest = round($deposit->interestEarnedBy($until) - (float) $deposit->interest_paid_out, 2);
            if ($interest <= 0) {
                return;
            }
            $tax = $this->taxes->on($deposit->client, $interest);
            $deposit->update(['interest_paid_out' => (float) $deposit->interest_paid_out + $interest, 'interest_paid_until' => $until->toDateString(), 'tax_withheld' => (float) $deposit->tax_withheld + $tax]);
            $transaction = $this->savings->fromDeposit($this->accountOf($deposit), $interest - $tax, 'Interest of deposit '.$deposit->deposit_no.' to '.$until->format('d M Y'), (int) $deposit->created_by);
            $transaction->update(['journal_id' => $this->journals->post($this->journals->fixedDepositInterest($deposit, $transaction->id, $interest, $tax, $date->toDateString()))?->id]);
            $this->note($deposit, $interest, $tax, $date);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function openRecurring(array $data, int $userId): RecurringDeposit
    {
        return DB::transaction(function () use ($data, $userId): RecurringDeposit {
            $this->ensureOwnAccount($data);
            $this->ensureClientMayOpen((int) $data['client_id'], (int) $data['institution_id']);
            $start = Carbon::parse($data['start_date'] ?? today())->startOfDay();
            if ($start->lt(today()->subDays(self::DAYS_BACK)) || $start->gt(today()->addMonth())) {
                throw new \DomainException('The first contribution is due at most '.self::DAYS_BACK.' days ago, and within a month from now.');
            }
            $every = $data['installment_frequency'];
            $deposit = RecurringDeposit::create([
                ...$data, 'deposit_no' => $this->number(RecurringDeposit::class, 'RD'), 'paid_installments' => 0, 'balance' => 0,
                'start_date' => $start->toDateString(), 'maturity_date' => RecurringDeposit::dueOn($start, (int) $data['total_installments'], $every)->toDateString(), 'status' => 'Active', 'created_by' => $userId,
            ]);
            // The first contribution is due on opening, the rest after it.
            for ($number = 0; $number < $data['total_installments']; $number++) {
                $deposit->installments()->create(['installment_no' => $number + 1, 'amount' => $data['installment_amount'], 'due_date' => RecurringDeposit::dueOn($start, $number, $every)->toDateString(), 'status' => 'Pending']);
            }
            AuditLog::record('CREATE', $deposit, $deposit->deposit_no, 'Opened recurring deposit');

            return $deposit;
        });
    }

    /** Receives the next unpaid contributions. */
    public function contribute(RecurringDeposit $deposit, int $count, string $method, int $userId, ?string $reference = null): float
    {
        return DB::transaction(function () use ($deposit, $count, $method, $userId, $reference): float {
            $deposit = RecurringDeposit::withoutGlobalScopes()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if ($deposit->status !== 'Active') {
                throw new \DomainException('This deposit is not active.');
            }
            $unpaid = $deposit->installments()->where('status', '!=', 'Paid')->orderBy('installment_no')->limit($count)->get();
            if ($unpaid->count() < $count) {
                throw new \DomainException('Only '.$unpaid->count().' installment(s) remain unpaid.');
            }
            $amount = (float) $unpaid->sum('amount');
            $fees = (float) $unpaid->sum(fn (RecurringDepositInstallment $installment) => $deposit->feeFor($installment, today()));
            $reference = SavingsReferences::take((int) $deposit->institution_id, $method, $reference);
            if ($method === JournalPoster::FROM_SAVINGS) {
                $this->savings->toDeposit($this->accountOf($deposit), $amount + $fees, $deposit->deposit_no, $userId);
            }
            $unpaid->each(function (RecurringDepositInstallment $installment) use ($deposit, $method, $userId, $reference): void {
                $installment->update(['status' => 'Paid', 'paid_date' => today()->toDateString(), 'payment_method' => $method, 'payer_reference' => $reference, 'late_fee' => $deposit->feeFor($installment, today())]);
                $this->journals->post($this->journals->recurringDepositPayment($deposit, $installment, $userId), again: $this->journals->isUndone('recurring_deposit_payment', $installment->id));
            });
            $deposit->update(['paid_installments' => $deposit->paid_installments + $count, 'balance' => $deposit->balance + $amount]);
            AuditLog::record('DEPOSIT', $deposit, $deposit->deposit_no, "Received {$count} installment(s), TZS ".number_format($amount + $fees, 2));

            return $amount + $fees;
        });
    }

    /** Takes the contributions that are due from the client's savings. */
    public function collect(RecurringDeposit $deposit, Carbon $date): void
    {
        $due = $deposit->installments()->where('status', '!=', 'Paid')->whereDate('due_date', '<=', $date)->count();
        for ($number = 0; $number < $due; $number++) {
            try {
                $this->contribute($deposit, 1, JournalPoster::FROM_SAVINGS, (int) $deposit->created_by);
            } catch (\DomainException) {
                // Not enough savings: tried again tomorrow.
                return;
            }
        }
    }

    public function closeRecurring(RecurringDeposit $deposit, string $paidInto, int $userId, ?string $reference = null): float
    {
        return DB::transaction(function () use ($deposit, $paidInto, $userId, $reference): float {
            $deposit = $this->lockOpen($deposit);
            $this->ensureOwnerLives($deposit, $paidInto);
            $principal = (float) $deposit->balance;
            $interest = $deposit->interestIfClosedOn(today());
            $tax = $this->taxes->on($deposit->client, $interest);
            $deposit->update([
                'status' => 'Closed', 'closed_date' => today()->toDateString(), 'interest_paid' => $interest, 'early_close_penalty' => $deposit->interestEarnedBy(today()) - $interest,
                'tax_withheld' => $tax, 'paid_into' => $paidInto, 'balance' => 0, 'paid_reference' => SavingsReferences::take((int) $deposit->institution_id, $paidInto, $reference),
            ]);
            $pays = round($principal + $interest - $tax, 2);
            $this->journals->post($this->journals->recurringDepositClosed($deposit, $principal, $userId));
            $this->note($deposit, $interest, $tax);
            if ($paidInto === JournalPoster::FROM_SAVINGS && $pays > 0) {
                $this->savings->fromDeposit($this->accountOf($deposit), $pays, 'Deposit '.$deposit->deposit_no.' ended', $userId);
            }
            AuditLog::record('CLOSE', $deposit, $deposit->deposit_no, 'Closed recurring deposit, interest paid TZS '.number_format($interest, 2).($tax > 0 ? ', tax TZS '.number_format($tax) : ''));

            return $pays;
        });
    }

    public function matureRecurring(RecurringDeposit $deposit): void
    {
        $deposit->at_maturity === 'savings' && $deposit->savings_account_id && ! $deposit->client()->withoutGlobalScopes()->value('died_on')
            ? $this->closeRecurring($deposit, JournalPoster::FROM_SAVINGS, (int) $deposit->created_by)
            : $deposit->update(['status' => 'Matured']);
    }

    private function expect(FixedDeposit $deposit): void
    {
        $deposit->expected_interest = $deposit->interestEarnedBy($deposit->maturity_date);
        $deposit->maturity_amount = $deposit->principal_amount + $deposit->expected_interest;
    }

    /** @param  array<string, mixed>  $data */
    private function ensureOwnAccount(array $data): void
    {
        $needs = ($data['payment_method'] ?? null) === JournalPoster::FROM_SAVINGS || in_array($data['at_maturity'] ?? 'wait', ['savings', 'renew_principal'], true)
            || ($data['interest_every'] ?? 'end') !== 'end' || ($data['auto_pay'] ?? false);
        $account = SavingsAccount::find($data['savings_account_id'] ?? null);
        if ($needs && ! $account) {
            throw new \DomainException('Choose the savings account of the client.');
        }
        if ($account && ($account->client_id !== (int) $data['client_id'] || $account->status !== 'Active')) {
            throw new \DomainException('The savings account must be a running one of the same client.');
        }
        if ($account && ($data['auto_pay'] ?? false) && (int) $account->signs_needed > 1) {
            throw new \DomainException('Account '.$account->account_no.' needs '.$account->signs_needed.' signatures, so contributions cannot be taken from it by themselves.');
        }
    }

    private function ensureClientMayOpen(int $clientId, int $institutionId): void
    {
        $client = Client::withoutGlobalScopes()->findOrFail($clientId);
        if (! $client->is_active || $client->died_on) {
            throw new \DomainException($client->full_name.' is switched off, so nothing new can be opened.');
        }
        $this->law->ensureMayTake(null, $institutionId);
    }

    /** What belonged to a client who died goes through the savings account to the heirs. */
    private function ensureOwnerLives(FixedDeposit|RecurringDeposit $deposit, string $paidInto): void
    {
        if ($paidInto !== JournalPoster::FROM_SAVINGS && $deposit->client()->withoutGlobalScopes()->value('died_on')) {
            throw new \DomainException('The owner has died. Gather the deposits on the page of the estate, and pay the heirs from there.');
        }
    }

    private function accountOf(FixedDeposit|RecurringDeposit $deposit): SavingsAccount
    {
        return SavingsAccount::withoutGlobalScopes()->find($deposit->savings_account_id) ?? throw new \DomainException('This deposit has no savings account to use.');
    }

    /**
     * @template T of FixedDeposit|RecurringDeposit
     *
     * @param  T  $deposit
     * @return T
     */
    private function lockOpen(FixedDeposit|RecurringDeposit $deposit): FixedDeposit|RecurringDeposit
    {
        // Under a lock so a double click cannot pay the deposit out twice.
        $deposit = $deposit::withoutGlobalScopes()->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
        abort_unless(in_array($deposit->status, ['Active', 'Matured'], true), 403, 'This deposit is already closed.');

        return $deposit;
    }

    private function note(FixedDeposit|RecurringDeposit $deposit, float $interest, float $tax, ?Carbon $date = null): void
    {
        $client = Client::withoutGlobalScopes()->find($deposit->client_id);
        if ($client) {
            $this->taxes->note($client, $deposit instanceof FixedDeposit ? 'fixed_deposit' : 'recurring_deposit', $deposit->id, $deposit->deposit_no, $interest, $tax, ($date ?? $deposit->closed_date ?? today())->toDateString());
        }
    }

    /** @param  class-string<FixedDeposit|RecurringDeposit>  $model */
    private function number(string $model, string $prefix): string
    {
        return $prefix.'-'.str_pad((string) (((int) $model::withoutGlobalScopes()->max('id')) + 1), 5, '0', STR_PAD_LEFT);
    }
}
