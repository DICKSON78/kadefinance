<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\InterestPosting;
use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every movement on a savings account: the balance, the transaction, its journal and the
 * audit line are written together or not at all. Rule breaches are \DomainException.
 */
class SavingsService
{
    private const PREFIX = [
        'Deposit' => 'DEP', 'Withdrawal' => 'WDR', 'Interest' => 'INT', 'Loan_Payment' => 'LPY',
        'Loan_Payment_Return' => 'LPR', 'Deposit_Reversal' => 'RVS', 'Withdrawal_Reversal' => 'RVS', 'Opening' => 'OPN', 'Loan_Refund' => 'LRF', 'Loan_Refund_Return' => 'RVS', 'Transfer_Out' => 'TRF', 'Transfer_In' => 'TRF',
        'Charge' => 'CHG', 'Tax' => 'TAX', 'Overdraft_Interest' => 'ODI', 'To_Deposit' => 'TDP', 'From_Deposit' => 'TDP', 'Unclaimed' => 'UNC', 'Unclaimed_Return' => 'UNC', 'To_Shares' => 'SHR', 'From_Shares' => 'SHR', 'Dividend' => 'DIV',
    ];

    public function __construct(private JournalPoster $journals) {}

    /** The balance an account had in the system used before. No money moves. */
    public function bringOver(SavingsAccount $account, float $amount, string $date, int $userId): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $date, $userId): SavingsTransaction {
            $transaction = $this->move($this->lockActive($account), 'Opening', $amount, 'Balance brought over', $userId, ['created_at' => CarbonImmutable::parse($date)]);
            $transaction->update(['journal_id' => $this->journals->post($this->journals->openingSavings($transaction, $date))?->id]);

            return $transaction;
        });
    }

    /** @param  array{center_meeting_id?: int, created_at?: \DateTimeInterface}  $extra */
    public function deposit(SavingsAccount $account, float $amount, string $method, ?string $description, int $userId, array $extra = []): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $method, $description, $userId, $extra): SavingsTransaction {
            $account = $this->lockActive($account);
            $transaction = $this->move($account, 'Deposit', $amount, $description ?: 'Savings account deposit', $userId, ['payment_method' => $method, ...$extra]);
            $this->postJournal($transaction);
            AuditLog::record('DEPOSIT', $account, $account->account_no, 'Deposit TZS '.number_format($amount, 2));
            app(SavingsCharges::class)->collect($account, $userId);
            app(Campaigns::class)->happened('savings.deposit', $account->client, amount: $amount);

            return $transaction;
        });
    }

    public function withdraw(SavingsAccount $account, float $amount, string $method, ?string $description, int $userId): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $method, $description, $userId): SavingsTransaction {
            // Checked under a lock so two withdrawals cannot both spend the same balance.
            $account = $this->lockActive($account);
            $this->ensureMayTakeOut($account, $amount, app(SavingsCharges::class)->ofWithdrawal($account, $amount));
            $transaction = $this->move($account, 'Withdrawal', $amount, $description ?: 'Savings withdrawal', $userId, ['payment_method' => $method]);
            $this->postJournal($transaction);
            AuditLog::record('WITHDRAW', $account, $account->account_no, 'Withdrawal TZS '.number_format($amount, 2));
            app(SavingsCharges::class)->takeForWithdrawal($account, $amount, $userId);
            app(Campaigns::class)->happened('savings.withdrawal', $account->client, amount: $amount);

            return $transaction;
        });
    }

    /**
     * Pay a loan of the same client out of the account. Savings held as security may be used:
     * that is what they are held for. No cash moves; what is owed to the saver falls with the loan.
     */
    public function payLoan(SavingsAccount $account, Loan $loan, float $amount, int $userId): LoanRepayment
    {
        return DB::transaction(function () use ($account, $loan, $amount, $userId): LoanRepayment {
            $account = $this->lockActive($account);

            if ($loan->client_id !== $account->client_id || ! in_array($loan->status, ['Disbursed', 'Active'], true)) {
                throw new \DomainException('Choose a running loan of the same client.');
            }
            // Savings behind somebody else's loan are not free to pay this one.
            $elsewhere = LoanGuarantee::withoutGlobalScopes()->where('savings_account_id', $account->id)->where('loan_id', '!=', $loan->id)->standing()->get()->sum(fn (LoanGuarantee $guarantee) => $guarantee->left());
            if ($elsewhere > 0 && $amount > (float) $account->balance - $elsewhere) {
                throw new \DomainException('TZS '.number_format($elsewhere).' on this account stands behind another loan.');
            }
            if ($amount > (float) $account->balance) {
                throw new \DomainException('Insufficient balance. Balance: TZS '.number_format((float) $account->balance));
            }

            $transaction = $this->move($account, 'Loan_Payment', $amount, 'Payment of loan '.$loan->loan_no, $userId);

            $repayment = app(RepaymentService::class)->record(
                $loan, $amount, today(), JournalPoster::FROM_SAVINGS, 'From savings '.$account->account_no, $userId,
                links: ['savings_transaction_id' => $transaction->id],
            );
            $transaction->update(['journal_id' => $repayment->journal()?->id]);

            return $repayment;
        });
    }

    /** Money moves between two accounts of the institution. What it owes savers stays the same unless the products book to different accounts. */
    public function transfer(SavingsAccount $from, SavingsAccount $to, float $amount, ?string $reference, int $userId): void
    {
        DB::transaction(function () use ($from, $to, $amount, $reference, $userId): void {
            if ($from->id === $to->id) {
                throw new \DomainException('Cannot transfer to the same account.');
            }
            // Locked in id order so opposite transfers cannot deadlock.
            SavingsAccount::withoutGlobalScopes()->whereKey([$from->id, $to->id])->orderBy('id')->lockForUpdate()->get();
            [$from, $to] = [$this->lockActive($from), $this->lockActive($to)];
            $this->ensureMayTakeOut($from, $amount);
            $reference = $reference ?: 'Transfer';
            $out = $this->move($from, 'Transfer_Out', $amount, 'Transfer to '.$to->account_no, $userId, ['reference' => $reference]);
            $in = $this->move($to, 'Transfer_In', $amount, 'Transfer from '.$from->account_no, $userId, ['reference' => $reference]);
            if ($journal = $this->journals->post($this->journals->savingsTransfer($out, $in))) {
                SavingsTransaction::whereKey([$out->id, $in->id])->update(['journal_id' => $journal->id]);
            }
            AuditLog::record('TRANSFER', $from, $from->account_no, 'Transfer TZS '.number_format($amount, 2).' to '.$to->account_no);
        });
    }

    /** Savings held behind a loan pay it, whoever they belong to. */
    public function payFromGuarantee(LoanGuarantee $guarantee, float $amount, int $userId): LoanRepayment|LoanRecovery
    {
        return DB::transaction(function () use ($guarantee, $amount, $userId): LoanRepayment|LoanRecovery {
            $account = $this->lockActive($guarantee->account);
            $loan = $guarantee->loan;
            if ($amount > (float) $account->balance) {
                throw new \DomainException('Insufficient balance. Balance: TZS '.number_format((float) $account->balance));
            }
            $transaction = $this->move($account, 'Loan_Payment', $amount, 'Held savings paid loan '.$loan->loan_no, $userId, ['loan_guarantee_id' => $guarantee->id]);
            $note = 'From held savings '.$account->account_no.' of '.$account->client?->full_name;
            $payment = $loan->status === 'Written_Off'
                ? app(Recoveries::class)->record($loan, $amount, today(), JournalPoster::FROM_SAVINGS, $note, $userId, ['savings_transaction_id' => $transaction->id])
                : app(RepaymentService::class)->record($loan, $amount, today(), JournalPoster::FROM_SAVINGS, $note, $userId, links: ['savings_transaction_id' => $transaction->id]);
            $transaction->update(['journal_id' => $this->journals->existing($payment instanceof LoanRecovery ? 'loan_recovery' : 'loan_repayment', $payment->id)?->id]);

            return $payment;
        });
    }

    /** Money a borrower paid above a loan goes into their savings. The journal is the refund's. */
    public function addRefund(SavingsAccount $account, float $amount, string $description, int $userId): SavingsTransaction
    {
        return $this->move($this->lockActive($account), 'Loan_Refund', $amount, $description, $userId);
    }

    public function takeRefundBack(SavingsTransaction $refund, string $reason, int $userId): void
    {
        $account = $this->lockActive($refund->account);
        if ((float) $refund->amount > (float) $account->balance) {
            throw new \DomainException('The money has already been taken out of the savings.');
        }
        $refund->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
        $this->move($account, 'Loan_Refund_Return', (float) $refund->amount, 'Reversed: '.$reason, $userId);
    }

    /** Money that paid a loan goes back to the account when that payment is reversed. The reversing journal is the loan's. */
    public function returnLoanPayment(SavingsTransaction $payment, string $reason, int $userId): void
    {
        $account = SavingsAccount::withoutGlobalScopes()->whereKey($payment->savings_account_id)->lockForUpdate()->firstOrFail();
        if ($account->status !== 'Active') {
            throw new \DomainException('The savings account that paid this loan is closed, so the payment cannot be reversed.');
        }
        $payment->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
        $this->move($account, 'Loan_Payment_Return', (float) $payment->amount, 'Loan payment reversed: '.$reason, $userId);
    }

    /** Undo a deposit or withdrawal typed by mistake with the opposite movement, dated today. */
    public function reverse(SavingsTransaction $transaction, string $reason, int $userId): SavingsTransaction
    {
        return DB::transaction(function () use ($transaction, $reason, $userId): SavingsTransaction {
            $account = $this->lockActive($transaction->account);
            $transaction->refresh();

            if ($transaction->reversed_at) {
                throw new \DomainException('This transaction has already been reversed.');
            }
            if (! in_array($transaction->type, ['Deposit', 'Withdrawal'], true)) {
                throw new \DomainException('Only a deposit or a withdrawal can be reversed here.');
            }
            $amount = (float) $transaction->amount;
            if ($transaction->type === 'Deposit' && $amount > (float) $account->balance) {
                throw new \DomainException('The money has already been taken out. Balance: TZS '.number_format((float) $account->balance));
            }

            $transaction->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            $undo = $this->move($account, $transaction->type.'_Reversal', $amount, 'Reversal of '.$transaction->reference.': '.$reason, $userId);

            $original = $this->journals->existing($transaction->type === 'Deposit' ? 'savings_deposit' : 'savings_withdrawal', $transaction->id);
            if ($original) {
                $undo->update(['journal_id' => $this->journals->post($this->journals->reversal($original, 'savings_reversal', $transaction->id, $reason, $userId))?->id]);
            }
            AuditLog::record('REVERSE', $account, $account->account_no, 'Reversed '.$transaction->reference.' TZS '.number_format($amount).': '.$reason);

            return $undo;
        });
    }

    /** What the product allows to leave the account, by withdrawal or transfer, and the charge on it. Zero means no limit was set. */
    public function ensureMayTakeOut(SavingsAccount $account, float $amount, float $charge = 0): void
    {
        $product = $account->product;
        $today = $account->transactions()->whereIn('type', ['Withdrawal', 'Transfer_Out'])->whereNull('reversed_at')->whereDate('created_at', today())->get(['amount']);
        $overdraft = (float) $account->overdraft_limit;
        $left = round((float) $account->balance + $overdraft - $amount - $charge, 2);
        $held = (float) $account->held_amount;
        $behind = $account->guaranteed();

        $problem = match (true) {
            $left < 0 => 'Insufficient balance. Balance: TZS '.number_format($account->balance).($overdraft > 0 ? ', and at most TZS '.number_format($overdraft).' below zero' : '').($charge > 0 ? '. The withdrawal costs TZS '.number_format($charge) : ''),
            $account->lockedUntil() !== null => 'The savings are locked in until '.$account->lockedUntil()->format('d M Y').'.',
            $left < $held => 'TZS '.number_format($held).' is held on this account'.($account->held_reason ? ': '.$account->held_reason : '').'. At most TZS '.number_format(max(0, $account->balance - $held)).' can be taken out.',
            $left < $held + $behind => 'TZS '.number_format($behind).' stands behind '.($held > 0 ? 'loans, and TZS '.number_format($held).' is held besides' : 'loans').'. At most TZS '.number_format(max(0, $account->balance - $held - $behind)).' can be taken out.',
            $overdraft <= 0 && $left < (float) $product?->min_balance => 'TZS '.number_format($product->min_balance).' must stay in the account. Close the account to take everything out.',
            $product?->max_withdrawal_per_day > 0 && $today->sum('amount') + $amount > $product->max_withdrawal_per_day => 'Daily withdrawals are limited to TZS '.number_format($product->max_withdrawal_per_day).'.',
            $product?->withdrawal_limit_count > 0 && $today->count() >= $product->withdrawal_limit_count => 'Only '.$product->withdrawal_limit_count.' withdrawals a day are allowed.',
            default => null,
        };

        if ($problem) {
            throw new \DomainException($problem);
        }
    }

    /**
     * Add interest to every active account of a product, from the day after the last posting to
     * the given date. Either the whole product is posted or, when one account fails, none of it.
     *
     * @return array{product: string, accounts: int, interest: float, message: string, errors: list<string>}
     */
    public function postInterest(SavingsProduct $product, CarbonImmutable $until, ?CarbonImmutable $firstDay, int $userId): array
    {
        $nothing = fn (string $message, array $errors = []): array => ['product' => $product->name, 'accounts' => 0, 'interest' => 0.0, 'message' => $message, 'errors' => $errors];

        if ($product->interest_posting_frequency === 'maturity') {
            return $nothing('Skipped - interest posted at maturity');
        }
        if ((float) $product->interest_rate <= 0 && (float) $product->overdraft_rate <= 0) {
            return $nothing('Skipped - product has no interest rate');
        }

        $last = InterestPosting::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Posted')->max('period_end');
        $from = $last ? CarbonImmutable::parse($last)->addDay() : ($firstDay ?? $until->subDays(29));
        if ($from->gt($until)) {
            return $nothing('Already posted for this period');
        }

        try {
            return DB::transaction(function () use ($product, $from, $until, $userId): array {
                $count = 0;
                $total = 0.0;

                foreach (SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->orderBy('id')->lazyById(200) as $account) {
                    $account = SavingsAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                    $days = "{$from->format('d M Y')} to {$until->format('d M Y')}";
                    $owed = $this->overdraftInterest($account, $product, $from, $until);
                    $interest = $this->interestEarned($account, $product, $from, $until);
                    if ($owed > 0) {
                        $this->postJournal($this->move($account, 'Overdraft_Interest', $owed, "Interest at {$product->overdraft_rate}% on days below zero, {$days}", $userId), $until->toDateString());
                    }
                    if ($interest <= 0) {
                        continue;
                    }
                    $account->increment('interest_accrued', $interest);
                    $this->giveInterest($account, $interest, "Interest at {$product->interest_rate}% on daily balances, {$days}", $until, $userId);
                    $count++;
                    $total += $interest;
                }

                InterestPosting::create([
                    'institution_id' => $product->institution_id, 'product_id' => $product->id, 'posting_date' => $until->toDateString(),
                    'period_start' => $from->toDateString(), 'period_end' => $until->toDateString(),
                    'total_accounts' => $count, 'total_interest' => $total,
                    'status' => $count > 0 ? 'Posted' : 'No Accounts', 'created_by' => $userId,
                ]);

                return ['product' => $product->name, 'accounts' => $count, 'interest' => $total, 'errors' => [],
                    'message' => $count.' account(s), '.$from->format('d M Y').' to '.$until->format('d M Y')];
            });
        } catch (\DomainException $e) {
            return $nothing('Nothing was posted', [$e->getMessage()]);
        }
    }

    /** Interest goes to the account itself or to another one of the same client. The tax on it is kept back at once. */
    private function giveInterest(SavingsAccount $account, float $interest, string $description, CarbonImmutable $until, int $userId): void
    {
        $to = $account;
        if ($account->interest_to_id) {
            $other = SavingsAccount::withoutGlobalScopes()->whereKey($account->interest_to_id)->lockForUpdate()->first();
            if ($other?->status === 'Active') {
                $to = $other;
                $description .= ', of account '.$account->account_no;
            }
        }
        $transaction = $this->move($to, 'Interest', $interest, $description, $userId);
        $this->postJournal($transaction, $until->toDateString());

        $taxes = app(InterestTaxes::class);
        if (($tax = $taxes->on($account->client, $interest)) > 0) {
            $this->postJournal($this->move($to, 'Tax', $tax, 'Withholding tax on interest', $userId), $until->toDateString());
            $taxes->note($account->client, 'savings', $transaction->id, $account->account_no, $interest, $tax, $until->toDateString());
        }
    }

    /** Interest on the days the account was below zero. */
    public function overdraftInterest(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until): float
    {
        return (float) $product->overdraft_rate <= 0 ? 0.0 : $this->interestOfDays($account, $product, $from, $until, (float) $product->overdraft_rate, fn (float $balance): float => max(0, -$balance));
    }

    /** Products that post interest by themselves, of all institutions, on the day after their period ends. */
    public function interestDue(CarbonImmutable $lastDay): Collection
    {
        $ends = ['monthly' => $lastDay->isLastOfMonth(), 'quarterly' => $lastDay->isSameDay($lastDay->endOfQuarter()), 'annually' => $lastDay->isSameDay($lastDay->endOfYear())];

        return SavingsProduct::withoutGlobalScopes()->where('is_active', true)->where('posts_itself', true)->where('type', 'savings')->whereIn('interest_posting_frequency', array_keys(array_filter($ends)))->get();
    }

    /**
     * Interest for each day on the balance at the end of that day, so money that came in late
     * or left early earns only for the days it was there.
     */
    public function interestEarned(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until): float
    {
        $minimum = (float) $product->min_balance_for_interest;

        return $this->interestOfDays($account, $product, $from, $until, (float) $product->interest_rate, fn (float $balance): float => $balance > 0 && $balance >= $minimum ? $balance : 0.0);
    }

    /** @param  \Closure(float): float  $counts  How much of the balance of a day earns or owes interest. */
    private function interestOfDays(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until, float $rate, \Closure $counts): float
    {
        $movements = $account->transactions()->where('created_at', '>=', $from->startOfDay())->orderBy('created_at')->orderBy('id')->get();
        $signed = fn (SavingsTransaction $movement): float => $movement->isCredit() ? (float) $movement->amount : -(float) $movement->amount;

        // Walk back from today's balance: what was there when the period began.
        $balance = (float) $account->balance - $movements->sum($signed);
        $byDay = $movements->groupBy(fn (SavingsTransaction $movement) => $movement->created_at->toDateString());
        $opened = $account->opened_at?->toDateString();
        $sum = 0.0;

        for ($day = $from; $day->lte($until); $day = $day->addDay()) {
            $balance += ($byDay[$day->toDateString()] ?? collect())->sum($signed);
            if (! $opened || $day->toDateString() >= $opened) {
                $sum += $counts($balance);
            }
        }

        return round($sum * $rate / 100 / ((string) $product->days_in_year === '360' ? 360 : 365), 2);
    }

    /** Money that opens or feeds a fixed or recurring deposit. The journal is the deposit's. */
    public function toDeposit(SavingsAccount $account, float $amount, string $depositNo, int $userId): SavingsTransaction
    {
        $account = $this->lockActive($account);
        $this->ensureMayTakeOut($account, $amount);

        return $this->move($account, 'To_Deposit', $amount, 'To deposit '.$depositNo, $userId);
    }

    public function fromDeposit(SavingsAccount $account, float $amount, string $description, int $userId): SavingsTransaction
    {
        return $this->move($this->lockActive($account), 'From_Deposit', $amount, $description, $userId);
    }

    /** Savings that buy shares of the same member. The journal is the share movement's. */
    public function toShares(SavingsAccount $account, float $amount, string $description, int $userId): SavingsTransaction
    {
        $account = $this->lockActive($account);
        $this->ensureMayTakeOut($account, $amount);

        return $this->move($account, 'To_Shares', $amount, $description, $userId);
    }

    /** Money from shares: what they were given back for, or a dividend. The journal is written there. */
    public function fromShares(SavingsAccount $account, float $amount, string $description, int $userId, string $type = 'From_Shares'): SavingsTransaction
    {
        return $this->move($this->lockActive($account), $type, $amount, $description, $userId);
    }

    /** Takes a charge from an account that the caller has locked. The journal is the charge's. */
    public function takeCharge(SavingsAccount $account, float $amount, string $name, string $reference, int $userId): SavingsTransaction
    {
        return $this->move($account, 'Charge', $amount, $name, $userId, ['reference' => $reference]);
    }

    /** Savings nobody came for in all the years the product allows. The owner can still claim them. */
    public function makeUnclaimed(SavingsAccount $account, string $date, int $userId): void
    {
        DB::transaction(function () use ($account, $date, $userId): void {
            $account = $this->lockActive($account);
            if ((float) $account->held_amount > 0 || $account->guaranteed() > 0 || (float) $account->balance <= 0) {
                return;
            }
            $amount = (float) $account->balance;
            $this->postJournal($this->move($account, 'Unclaimed', $amount, 'Nobody used the account for '.$account->product?->unclaimed_days.' days', $userId), $date);
            $account->update(['status' => 'Unclaimed', 'unclaimed_amount' => $amount, 'unclaimed_on' => $date]);
            AuditLog::record('UNCLAIMED', $account, $account->account_no, 'TZS '.number_format($amount).' moved to unclaimed savings');
        });
    }

    /** The owner came back: the account opens again with all its money. */
    public function giveBack(SavingsAccount $account, int $userId): void
    {
        DB::transaction(function () use ($account, $userId): void {
            $account = SavingsAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($account->status !== 'Unclaimed') {
                throw new \DomainException('The savings of this account are not unclaimed.');
            }
            $amount = (float) $account->unclaimed_amount;
            $account->update(['status' => 'Active', 'unclaimed_amount' => 0, 'unclaimed_on' => null]);
            $this->postJournal($this->move($account, 'Unclaimed_Return', $amount, 'The owner came back', $userId));
            AuditLog::record('CLAIMED', $account, $account->account_no, 'TZS '.number_format($amount).' given back to the owner');
        });
    }

    private function lockActive(SavingsAccount $account): SavingsAccount
    {
        $account = SavingsAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();
        if ($account->status !== 'Active') {
            throw new \DomainException('The account is not active.');
        }

        return $account;
    }

    /** @param  array<string, mixed>  $extra */
    private function move(SavingsAccount $account, string $type, float $amount, string $description, int $userId, array $extra = []): SavingsTransaction
    {
        if ($amount <= 0) {
            throw new \DomainException('The amount must be more than zero.');
        }
        $before = (float) $account->balance;
        $transaction = new SavingsTransaction([
            'savings_account_id' => $account->id, 'type' => $type, 'amount' => $amount, 'balance_before' => $before,
            'reference' => self::PREFIX[$type].'-'.str_pad((string) ((SavingsTransaction::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
            'description' => $description, 'created_by' => $userId,
        ]);
        $transaction->balance_after = round($before + ($transaction->isCredit() ? $amount : -$amount), 2);
        $transaction->forceFill($extra)->save();

        $account->balance = $transaction->balance_after;
        if (in_array($type, SavingsTransaction::BY_CLIENT, true)) {
            $account->is_dormant = false;
            $account->dormant_date = null;
        }
        $account->save();

        return $transaction;
    }

    private function postJournal(SavingsTransaction $transaction, ?string $date = null): void
    {
        $transaction->update(['journal_id' => $this->journals->post($this->journals->savings($transaction->load('account.product'), $date))?->id]);
    }
}
