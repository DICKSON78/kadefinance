<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FamilyMember;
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
        'Charge_Return' => 'RVS', 'Interest_Return' => 'RVS', 'Tax_Return' => 'RVS', 'Overdraft_Interest_Return' => 'RVS', 'Interest_Correction' => 'INC', 'Tax_Correction' => 'INC',
    ];

    /** How long before a lower rate, or a new overdraft rate, begins the savers must hear of it. */
    public const NOTICE_DAYS = 30;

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

    /** @param  array{center_meeting_id?: int, created_at?: \DateTimeInterface, payer_reference?: ?string}  $extra */
    public function deposit(SavingsAccount $account, float $amount, string $method, ?string $description, int $userId, array $extra = []): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $method, $description, $userId, $extra): SavingsTransaction {
            $account = $this->lockActive($account);
            $this->ensureOwnerLives($account);
            $this->ensureNotBlocked($account, 'in');
            app(DepositLaw::class)->ensureMayTake($account->product, (int) $account->institution_id);
            $transaction = $this->move($account, 'Deposit', $amount, $description ?: 'Savings account deposit', $userId, [
                'payment_method' => $method, ...$extra, 'payer_reference' => SavingsReferences::take((int) $account->institution_id, $method, $extra['payer_reference'] ?? null),
            ]);
            $this->postJournal($transaction);
            AuditLog::record('DEPOSIT', $account, $account->account_no, 'Deposit TZS '.number_format($amount, 2));
            app(SavingsCharges::class)->collect($account, $userId);
            app(Campaigns::class)->happened('savings.deposit', $account->client, amount: $amount);
            app(SavingsNotices::class)->moved($transaction);

            return $transaction;
        });
    }

    /** @param  array{payer_reference?: ?string, signed_by?: list<int>}  $extra */
    public function withdraw(SavingsAccount $account, float $amount, string $method, ?string $description, int $userId, array $extra = []): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $method, $description, $userId, $extra): SavingsTransaction {
            // Checked under a lock so two withdrawals cannot both spend the same balance.
            $account = $this->lockActive($account);
            $this->ensureMayTakeOut($account, $amount, app(SavingsCharges::class)->ofWithdrawal($account, $amount));
            $transaction = $this->move($account, 'Withdrawal', $amount, $description ?: 'Savings withdrawal', $userId, [
                'payment_method' => $method, 'signed_by' => $this->signed($account, $extra['signed_by'] ?? []), 'payer_reference' => SavingsReferences::take((int) $account->institution_id, $method, $extra['payer_reference'] ?? null),
            ]);
            $this->postJournal($transaction);
            AuditLog::record('WITHDRAW', $account, $account->account_no, 'Withdrawal TZS '.number_format($amount, 2));
            app(SavingsCharges::class)->takeForWithdrawal($account, $amount, $userId, $transaction);
            app(Campaigns::class)->happened('savings.withdrawal', $account->client, amount: $amount);
            app(SavingsNotices::class)->moved($transaction);

            return $transaction;
        });
    }

    /**
     * Pay a loan of the same client out of the account. Savings held as security may be used:
     * that is what they are held for. No cash moves; what is owed to the saver falls with the loan.
     *
     * @param  list<int>|null  $signedBy  Null when the owners agreed earlier, as with a standing order.
     */
    public function payLoan(SavingsAccount $account, Loan $loan, float $amount, int $userId, ?array $signedBy = null): LoanRepayment
    {
        return DB::transaction(function () use ($account, $loan, $amount, $userId, $signedBy): LoanRepayment {
            $account = $this->lockActive($account);
            $this->ensureNotBlocked($account, 'out');
            $signed = $signedBy === null ? null : $this->signed($account, $signedBy);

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

            $transaction = $this->move($account, 'Loan_Payment', $amount, 'Payment of loan '.$loan->loan_no, $userId, ['signed_by' => $signed]);

            $repayment = app(RepaymentService::class)->record(
                $loan, $amount, today(), JournalPoster::FROM_SAVINGS, 'From savings '.$account->account_no, $userId,
                links: ['savings_transaction_id' => $transaction->id],
            );
            $transaction->update(['journal_id' => $repayment->journal()?->id]);

            return $repayment;
        });
    }

    /** Money moves between two accounts of the institution. What it owes savers stays the same unless the products book to different accounts. */
    /** @param  list<int>|null  $signedBy  Null when the owner agreed earlier, as with a standing order. */
    public function transfer(SavingsAccount $from, SavingsAccount $to, float $amount, ?string $reference, int $userId, ?array $signedBy = null): void
    {
        DB::transaction(function () use ($from, $to, $amount, $reference, $userId, $signedBy): void {
            if ($from->id === $to->id) {
                throw new \DomainException('Cannot transfer to the same account.');
            }
            // Locked in id order so opposite transfers cannot deadlock.
            SavingsAccount::withoutGlobalScopes()->whereKey([$from->id, $to->id])->orderBy('id')->lockForUpdate()->get();
            [$from, $to] = [$this->lockActive($from), $this->lockActive($to)];
            $this->ensureMayTakeOut($from, $amount);
            $this->ensureOwnerLives($to);
            $this->ensureNotBlocked($to, 'in');
            app(DepositLaw::class)->ensureMayTake($to->product, (int) $to->institution_id);
            $reference = $reference ?: 'Transfer';
            $out = $this->move($from, 'Transfer_Out', $amount, 'Transfer to '.$to->account_no, $userId, ['reference' => $reference, 'signed_by' => $signedBy === null ? null : $this->signed($from, $signedBy)]);
            $in = $this->move($to, 'Transfer_In', $amount, 'Transfer from '.$from->account_no, $userId, ['reference' => $reference]);
            if ($journal = $this->journals->post($this->journals->savingsTransfer($out, $in))) {
                SavingsTransaction::whereKey([$out->id, $in->id])->update(['journal_id' => $journal->id]);
            }
            app(SavingsNotices::class)->moved($out);
            AuditLog::record('TRANSFER', $from, $from->account_no, 'Transfer TZS '.number_format($amount, 2).' to '.$to->account_no);
        });
    }

    /** Savings held behind a loan pay it, whoever they belong to. */
    public function payFromGuarantee(LoanGuarantee $guarantee, float $amount, int $userId): LoanRepayment|LoanRecovery
    {
        return DB::transaction(function () use ($guarantee, $amount, $userId): LoanRepayment|LoanRecovery {
            $account = $this->lockActive($guarantee->account);
            $this->ensureNotBlocked($account, 'out');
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
            // Taking a deposit back is money that leaves, and taking a withdrawal back is money that comes.
            $this->ensureNotBlocked($account, $transaction->type === 'Deposit' ? 'out' : 'in');
            $amount = (float) $transaction->amount;
            $promised = (float) $account->held_amount + $account->guaranteed();
            if ($transaction->type === 'Deposit' && $amount > (float) $account->balance - $promised) {
                throw new \DomainException($amount > (float) $account->balance
                    ? 'The money has already been taken out. Balance: TZS '.number_format((float) $account->balance)
                    : 'TZS '.number_format($promised).' of the balance is held or stands behind a loan. Free it first.');
            }

            $posted = $this->postedDays($account, $transaction);
            $before = $posted ? $this->interestEarned($account, $account->product, ...$posted) : 0.0;
            $transaction->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            $undo = $this->move($account, $transaction->type.'_Reversal', $amount, 'Reversal of '.$transaction->reference.': '.$reason, $userId);

            $original = $this->journals->existing($transaction->type === 'Deposit' ? 'savings_deposit' : 'savings_withdrawal', $transaction->id);
            if ($original) {
                $undo->update(['journal_id' => $this->journals->post($this->journals->reversal($original, 'savings_reversal', $transaction->id, $reason, $userId))?->id]);
            }
            foreach ($transaction->type === 'Withdrawal' ? app(SavingsCharges::class)->ofTransaction($transaction) : [] as $charge) {
                $this->move($account, 'Charge_Return', (float) $charge->amount, 'Charge of '.$transaction->reference.' given back', $userId);
                $this->journals->undo('charge', $charge->id, $reason, $userId);
                $charge->update(['status' => 'Returned']);
            }
            if ($posted) {
                $this->correctInterest($account, round($this->interestEarned($account, $account->product, ...$posted) - $before, 2), $transaction->reference, $userId);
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
        $this->ensureOwnerLives($account);
        $this->ensureNotBlocked($account, 'out');

        $problem = match (true) {
            $account->keptForLoan() => 'These savings came with a loan. They are given back when the loan is paid.',
            $left < 0 => 'Insufficient balance. Balance: TZS '.number_format($account->balance).($overdraft > 0 ? ', and at most TZS '.number_format($overdraft).' below zero' : '').($charge > 0 ? '. The withdrawal costs TZS '.number_format($charge) : ''),
            $account->isKeptForGoal() => $account->goalText(),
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
        if ((float) $product->interest_rate <= 0 && (float) $product->overdraft_rate <= 0 && ! $product->rates()->withoutGlobalScopes()->exists()) {
            return $nothing('Skipped - product has no interest rate');
        }

        $last = $this->postedUntil($product);
        // A posting that was undone is made again over the same days.
        $undone = InterestPosting::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Undone')->min('period_start');
        // The first posting reaches back to the oldest account, or the days before it would never be paid.
        $oldest = SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->selectRaw('MIN(COALESCE(opened_at, created_at)) as day')->value('day');
        $from = $last?->addDay() ?? $firstDay ?? ($undone ? CarbonImmutable::parse($undone) : ($oldest ? CarbonImmutable::parse($oldest)->startOfDay() : $until));
        if ($from->gt($until)) {
            return $nothing('Already posted for this period');
        }

        try {
            return DB::transaction(function () use ($product, $from, $until, $userId): array {
                $count = 0;
                $total = 0.0;
                $posting = InterestPosting::create([
                    'institution_id' => $product->institution_id, 'product_id' => $product->id, 'posting_date' => $until->toDateString(),
                    'period_start' => $from->toDateString(), 'period_end' => $until->toDateString(),
                    'total_accounts' => 0, 'total_interest' => 0, 'status' => 'No Accounts', 'created_by' => $userId,
                ]);

                foreach (SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->orderBy('id')->lazyById(200) as $account) {
                    $account = SavingsAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                    $interest = $this->settle($account->setRelation('product', $product), $from, $until, $until, $userId, $posting->id);
                    if ($interest > 0) {
                        $count++;
                        $total += $interest;
                    }
                }

                $touched = $count > 0 || SavingsTransaction::withoutGlobalScopes()->where('interest_posting_id', $posting->id)->exists();
                $posting->update(['total_accounts' => $count, 'total_interest' => $total, 'status' => $touched ? 'Posted' : 'No Accounts']);

                return ['product' => $product->name, 'accounts' => $count, 'interest' => $total, 'errors' => [],
                    'message' => $count.' account(s), '.$from->format('d M Y').' to '.$until->format('d M Y')];
            });
        } catch (\DomainException $e) {
            return $nothing('Nothing was posted', [$e->getMessage()]);
        }
    }

    /** The last day for which interest of a product was posted. */
    public function postedUntil(SavingsProduct $product): ?CarbonImmutable
    {
        $last = InterestPosting::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Posted')->max('period_end');

        return $last ? CarbonImmutable::parse($last) : null;
    }

    /** Takes the interest of the overdraft and gives the interest of the savings for a stretch of days. Returns what was given. */
    private function settle(SavingsAccount $account, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $date, int $userId, ?int $postingId = null): float
    {
        $product = $account->product;
        $days = "{$from->format('d M Y')} to {$until->format('d M Y')}";
        $owed = $this->overdraftInterest($account, $product, $from, $until);
        $interest = $this->interestEarned($account, $product, $from, $until);
        $last = $until->toDateString();
        if ($owed > 0) {
            $this->postJournal($this->move($account, 'Overdraft_Interest', $owed, 'Interest at '.$product->rateOn($last, 'overdraft_rate')."% on days below zero, {$days}", $userId, ['interest_posting_id' => $postingId]), $date->toDateString());
        }
        if ($interest <= 0) {
            return 0.0;
        }
        $account->increment('interest_accrued', $interest);
        $this->giveInterest($account, $interest, 'Interest at '.$product->rateOn($last)."% on daily balances, {$days}", $date, $userId, $postingId);

        return $interest;
    }

    /** Interest goes to the account itself or to another one of the same client. The tax on it is kept back at once. */
    private function giveInterest(SavingsAccount $account, float $interest, string $description, CarbonImmutable $until, int $userId, ?int $postingId = null): void
    {
        $to = $this->takesInterest($account);
        $transaction = $this->move($to, 'Interest', $interest, $description.($to->id === $account->id ? '' : ', of account '.$account->account_no), $userId, ['interest_posting_id' => $postingId]);
        $this->postJournal($transaction, $until->toDateString());

        $taxes = app(InterestTaxes::class);
        if (($tax = $taxes->on($account->client, $interest)) > 0) {
            $this->postJournal($this->move($to, 'Tax', $tax, 'Withholding tax on interest', $userId, ['interest_posting_id' => $postingId]), $until->toDateString());
            $taxes->note($account->client, 'savings', $transaction->id, $account->account_no, $interest, $tax, $until->toDateString());
        }
    }

    private function takesInterest(SavingsAccount $account): SavingsAccount
    {
        $other = $account->interest_to_id ? SavingsAccount::withoutGlobalScopes()->whereKey($account->interest_to_id)->lockForUpdate()->first() : null;

        return $other?->status === 'Active' ? $other : $account;
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null The days since a movement for which interest has already been posted. */
    private function postedDays(SavingsAccount $account, SavingsTransaction $transaction): ?array
    {
        $last = $account->product ? $this->postedUntil($account->product) : null;
        if (! $last || $last->lt($transaction->created_at->copy()->startOfDay())) {
            return null;
        }
        $first = CarbonImmutable::parse(InterestPosting::withoutGlobalScopes()->where('product_id', $account->product_id)->where('status', 'Posted')->min('period_start'));

        return [$first->max($transaction->created_at->toImmutable()->startOfDay()), $last];
    }

    /** A movement that was reversed had already changed interest that was given. The difference is given, or taken back, with its tax. */
    private function correctInterest(SavingsAccount $account, float $difference, string $reference, int $userId): void
    {
        if ($difference == 0) {
            return;
        }
        $today = CarbonImmutable::today();
        $account->update(['interest_accrued' => max(0, round((float) $account->interest_accrued + $difference, 2))]);
        if ($difference > 0) {
            $this->giveInterest($account, $difference, 'Interest put right after '.$reference.' was reversed', $today, $userId);

            return;
        }
        $to = $this->takesInterest($account);
        $taxes = app(InterestTaxes::class);
        $tax = $taxes->on($account->client, -$difference);
        if ((float) $to->balance < -$difference - $tax) {
            throw new \DomainException('This movement earned TZS '.number_format(-$difference).' of interest that has already been taken out of '.$to->account_no.'.');
        }
        if ($tax > 0) {
            $this->postJournal($this->move($to, 'Tax_Correction', $tax, 'Tax on interest put right after '.$reference.' was reversed', $userId), $today->toDateString());
        }
        $transaction = $this->move($to, 'Interest_Correction', -$difference, 'Interest put right after '.$reference.' was reversed', $userId);
        $this->postJournal($transaction, $today->toDateString());
        $taxes->note($account->client, 'savings', $transaction->id, $account->account_no, $difference, -$tax, $today->toDateString());
    }

    /** Takes back the last interest posted on a product, from every account that got it. All of it or none. */
    public function undoPosting(InterestPosting $posting, string $reason, int $userId): int
    {
        return DB::transaction(function () use ($posting, $reason, $userId): int {
            $posting = InterestPosting::withoutGlobalScopes()->whereKey($posting->id)->lockForUpdate()->firstOrFail();
            if ($posting->status !== 'Posted') {
                throw new \DomainException('This posting has already been undone.');
            }
            if (InterestPosting::withoutGlobalScopes()->where('product_id', $posting->product_id)->where('status', 'Posted')->whereDate('period_end', '>', $posting->period_end)->exists()) {
                throw new \DomainException('Interest was posted after this. Undo the latest posting first.');
            }
            $given = SavingsTransaction::withoutGlobalScopes()->where('interest_posting_id', $posting->id)->whereNull('reversed_at')->orderByDesc('id')->get();
            if ($given->isEmpty()) {
                throw new \DomainException('This posting is from before postings could be undone.');
            }
            $accounts = SavingsAccount::withoutGlobalScopes()->whereKey($given->pluck('savings_account_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $spent = $given->groupBy('savings_account_id')->filter(function (Collection $rows, int $id) use ($accounts): bool {
                $net = $rows->sum(fn (SavingsTransaction $row) => $row->isCredit() ? (float) $row->amount : -(float) $row->amount);

                return $accounts[$id]->status !== 'Active' || ($net > 0 && (float) $accounts[$id]->balance < $net);
            })->keys()->map(fn (int $id) => $accounts[$id]->account_no);
            if ($spent->isNotEmpty()) {
                throw new \DomainException('The interest has already been taken out of '.$spent->take(5)->implode(', ').($spent->count() > 5 ? ' and '.($spent->count() - 5).' more' : '').'.');
            }
            foreach ($given as $row) {
                $account = $accounts[$row->savings_account_id];
                $row->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
                $back = $this->move($account, $row->type.'_Return', (float) $row->amount, 'Taken back: '.$reason, $userId);
                $type = ['Interest' => 'savings_interest', 'Tax' => 'savings_tax', 'Overdraft_Interest' => 'savings_overdraft_interest'][$row->type];
                $this->journals->undo($type, $row->id, $reason, $userId);
                $back->update(['journal_id' => $this->journals->existing($type.'_reversal', $row->id)?->id]);
                if ($row->type === 'Interest') {
                    $account->update(['interest_accrued' => max(0, round((float) $account->interest_accrued - (float) $row->amount, 2))]);
                    app(InterestTaxes::class)->takeBack('savings', $row->id, today()->toDateString());
                }
            }
            $posting->update(['status' => 'Undone', 'undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => $reason]);
            AuditLog::record('REVERSE', $posting, $posting->product?->name, 'Undid interest from '.$posting->period_start->format('d M Y').' to '.$posting->period_end->format('d M Y').': '.$reason);

            return $accounts->count();
        });
    }

    /** @return array{interest: float, overdraft: float, tax: float} What an account would get, and owe, if it closed today. Today itself does not count. */
    public function owedToday(SavingsAccount $account): array
    {
        [$from, $until] = $this->openDays($account);
        $counts = $account->product && $from->lte($until);
        $interest = $counts ? $this->interestEarned($account, $account->product, $from, $until) : 0.0;

        return ['interest' => $interest, 'overdraft' => $counts ? $this->overdraftInterest($account, $account->product, $from, $until) : 0.0, 'tax' => app(InterestTaxes::class)->on($account->client, $interest)];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} The days up to yesterday for which no interest was posted yet. */
    private function openDays(SavingsAccount $account): array
    {
        $opened = ($account->opened_at ?? $account->created_at)->toImmutable()->startOfDay();
        $posted = $account->product ? $this->postedUntil($account->product)?->addDay() : null;

        return [$posted ? $opened->max($posted) : $opened, CarbonImmutable::yesterday()];
    }

    /**
     * Gives the interest up to yesterday, takes what is due, pays out the rest and closes the account.
     *
     * @param  array{payer_reference?: ?string, signed_by?: list<int>}  $extra
     */
    public function close(SavingsAccount $account, string $method, int $userId, array $extra = []): float
    {
        return DB::transaction(function () use ($account, $method, $userId, $extra): float {
            $account = $this->readyToClose($account, $userId);
            $this->ensureOwnerLives($account);
            $signed = $this->signed($account, $extra['signed_by'] ?? []);
            $balance = (float) $account->balance;
            if ($balance > 0) {
                $this->postJournal($this->move($account, 'Withdrawal', $balance, 'Account closed', $userId, [
                    'payment_method' => $method, 'signed_by' => $signed, 'payer_reference' => SavingsReferences::take((int) $account->institution_id, $method, $extra['payer_reference'] ?? null),
                ]));
            }
            $account->update(['balance' => 0, 'status' => 'Closed', 'closed_at' => now()]);
            AuditLog::record('CLOSE', $account, $account->account_no, 'Account closed, paid out TZS '.number_format($balance));

            return $balance;
        });
    }

    /**
     * Pays what a client who died had on an account to the heirs, by their shares, and closes it.
     *
     * @param  Collection<int, FamilyMember>  $heirs
     * @param  array<int, array{method: string, reference?: ?string}>  $ways  Heir id => how they are paid.
     */
    public function payHeirs(SavingsAccount $account, Collection $heirs, array $ways, int $userId): float
    {
        return DB::transaction(function () use ($account, $heirs, $ways, $userId): float {
            $account = $this->readyToClose($account, $userId);
            $left = $balance = (float) $account->balance;
            foreach ($heirs->values() as $number => $heir) {
                // The last one gets what rounding left over.
                $part = $number === $heirs->count() - 1 ? round($left, 2) : min($left, round($balance * (float) $heir->heir_share / 100));
                if ($part <= 0) {
                    continue;
                }
                $way = $ways[$heir->id] ?? ['method' => 'Cash'];
                $this->postJournal($this->move($account, 'Withdrawal', $part, 'Paid to the heir '.$heir->full_name.', '.strtolower((string) $heir->relationship).', '.(float) $heir->heir_share.'%', $userId, [
                    'payment_method' => $way['method'], 'payer_reference' => SavingsReferences::take((int) $account->institution_id, $way['method'], $way['reference'] ?? null),
                ]));
                $left -= $part;
            }
            $account->update(['balance' => 0, 'status' => 'Closed', 'closed_at' => now()]);
            AuditLog::record('CLOSE', $account, $account->account_no, 'Paid TZS '.number_format($balance).' to '.$heirs->count().' heir(s) and closed the account');

            return $balance;
        });
    }

    /** Everything that must be right before the last shilling leaves, with interest and charges settled. */
    private function readyToClose(SavingsAccount $account, int $userId): SavingsAccount
    {
        $account = $this->lockActive($account);
        $dead = $account->client?->died_on !== null;
        $problem = match (true) {
            $account->isBlocked('out') => $account->blockedText(),
            ! $dead && $account->isKeptForGoal() && $account->balance > 0 => $account->goalText(),
            ! $dead && $account->lockedUntil() !== null && $account->balance > 0 => 'The savings are locked in until '.$account->lockedUntil()->format('d M Y').'.',
            $account->held_amount > 0 => 'TZS '.number_format($account->held_amount).' is held on this account. Free it first.',
            ($behind = $account->guaranteed()) > 0 => 'TZS '.number_format($behind).' stands behind a loan. The account can be closed when that loan is paid.',
            $account->keptForLoan() => 'These savings came with a loan. They are given back when the loan is paid.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }
        [$from, $until] = $this->openDays($account);
        if ($account->product && $from->lte($until)) {
            $this->settle($account, $from, $until, CarbonImmutable::today(), $userId);
        }
        app(SavingsCharges::class)->collect($account, $userId);
        $account->refresh();
        if ($account->chargesDue()->exists() || $account->balance < 0) {
            throw new \DomainException($account->balance < 0 ? 'The account is TZS '.number_format(-$account->balance).' below zero. That must be paid first.' : 'Charges are due on this account. Pay or waive them first.');
        }

        return $account;
    }

    /** Somebody came to use an account that slept. The next movements need no second person. */
    public function wake(SavingsAccount $account): void
    {
        $account = $this->lockActive($account);
        $this->ensureOwnerLives($account);
        $account->update(['is_dormant' => false, 'dormant_date' => null, 'inactive_since' => null, 'woken_on' => null]);
        AuditLog::record('WAKE', $account, $account->account_no, 'The owner was seen and the account is in use again');
    }

    /** A court, the police or the institution itself stopped the account. */
    public function block(SavingsAccount $account, string $what, string $reason): void
    {
        DB::transaction(function () use ($account, $what, $reason): void {
            $account = $this->lockActive($account);
            $account->update(['blocked' => $what, 'block_reason' => $reason, 'blocked_on' => today()->toDateString()]);
            AuditLog::record('BLOCK', $account, $account->account_no, SavingsAccount::BLOCKS[$what].': '.$reason);
        });
    }

    public function unblock(SavingsAccount $account, string $reason): void
    {
        DB::transaction(function () use ($account, $reason): void {
            $account = $this->lockActive($account);
            if (! $account->blocked) {
                throw new \DomainException('This account is not blocked.');
            }
            $account->update(['blocked' => null, 'block_reason' => null, 'blocked_on' => null]);
            AuditLog::record('UNBLOCK', $account, $account->account_no, 'The account may be used again: '.$reason);
        });
    }

    /** @param  'in'|'out'  $way */
    private function ensureNotBlocked(SavingsAccount $account, string $way): void
    {
        if ($account->isBlocked($way)) {
            throw new \DomainException($account->blockedText());
        }
    }

    /** Money that several people must sign for does not leave for a deposit or shares, where nobody is asked to sign. */
    private function ensureOneSigns(SavingsAccount $account): void
    {
        if ((int) $account->signs_needed > 1) {
            throw new \DomainException('Account '.$account->account_no.' needs '.$account->signs_needed.' signatures. Transfer the money with them to an account of the client first.');
        }
    }

    private function ensureOwnerLives(SavingsAccount $account): void
    {
        if ($died = $account->client?->died_on) {
            throw new \DomainException($account->client->full_name.' died on '.$died->format('d M Y').'. The money goes to the heirs, on the page of the estate.');
        }
    }

    /**
     * @param  list<int>  $ids  See SavingsAccount::signers().
     * @return list<string>|null Who signed, when the account needs more than its one owner.
     */
    private function signed(SavingsAccount $account, array $ids): ?array
    {
        if ($account->kind === SavingsAccount::SINGLE) {
            return null;
        }
        $names = array_values(array_intersect_key($account->signers(), array_flip(array_map('intval', $ids))));
        if (count($names) < (int) $account->signs_needed) {
            throw new \DomainException('This account needs '.$account->signs_needed.' '.str('signature')->plural((int) $account->signs_needed).'. Tick who signed.');
        }

        return $names;
    }

    /** Interest on the days the account was below zero. */
    public function overdraftInterest(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until): float
    {
        return $this->interestOfDays($account, $product, $from, $until, 'overdraft_rate', fn (float $balance): float => max(0, -$balance));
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

        return $this->interestOfDays($account, $product, $from, $until, 'interest_rate', fn (float $balance): float => $balance > 0 && $balance >= $minimum ? $balance : 0.0);
    }

    /**
     * Each day at the rate of that day. A movement that was reversed counts as if it had never been.
     *
     * @param  'interest_rate'|'overdraft_rate'  $which
     * @param  \Closure(float): float  $counts  How much of the balance of a day earns or owes interest.
     */
    private function interestOfDays(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until, string $which, \Closure $counts): float
    {
        if ($product->rateOn($until->toDateString(), $which) <= 0 && $product->rateOn($from->toDateString(), $which) <= 0 && $product->rates->every(fn ($rate) => (float) $rate->{$which} <= 0)) {
            return 0.0;
        }
        $movements = $account->transactions()->withoutGlobalScopes()->where('created_at', '>=', $from->startOfDay())->whereNull('reversed_at')->whereNotIn('type', SavingsTransaction::UNDOING)->orderBy('created_at')->orderBy('id')->get();
        $signed = fn (SavingsTransaction $movement): float => $movement->isCredit() ? (float) $movement->amount : -(float) $movement->amount;

        // Walk back from today's balance: what was there when the period began.
        $balance = (float) $account->balance - $movements->sum($signed);
        $byDay = $movements->groupBy(fn (SavingsTransaction $movement) => $movement->created_at->toDateString());
        $opened = $account->opened_at?->toDateString();
        $sum = 0.0;

        for ($day = $from; $day->lte($until); $day = $day->addDay()) {
            $balance += ($byDay[$day->toDateString()] ?? collect())->sum($signed);
            if (! $opened || $day->toDateString() >= $opened) {
                $sum += $counts($balance) * $product->rateOn($day->toDateString(), $which);
            }
        }

        return round($sum / 100 / ((string) $product->days_in_year === '360' ? 360 : 365), 2);
    }

    /** Money that opens or feeds a fixed or recurring deposit. The journal is the deposit's. */
    public function toDeposit(SavingsAccount $account, float $amount, string $depositNo, int $userId): SavingsTransaction
    {
        $account = $this->lockActive($account);
        $this->ensureAwake($account);
        $this->ensureOneSigns($account);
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
        $this->ensureAwake($account);
        $this->ensureOneSigns($account);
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
            if ($account->blocked || (float) $account->held_amount > 0 || $account->guaranteed() > 0 || (float) $account->balance <= 0) {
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

    private function ensureAwake(SavingsAccount $account): void
    {
        if ($account->isWatched()) {
            throw new \DomainException('Nobody used account '.$account->account_no.' for a long time. Mark it as used again first, with a second person.');
        }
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
            'description' => $description, 'created_by' => $userId,
        ]);
        $transaction->balance_after = round($before + ($transaction->isCredit() ? $amount : -$amount), 2);
        $transaction->forceFill($extra)->save();
        // Numbered after its own row, so that two movements at the same moment never share a number.
        if (! isset($extra['reference'])) {
            $transaction->update(['reference' => self::PREFIX[$type].'-'.str_pad((string) $transaction->id, 6, '0', STR_PAD_LEFT)]);
        }

        $account->balance = $transaction->balance_after;
        if ($account->goal_amount > 0 && ! $account->goal_reached_on && $account->balance >= $account->goal_amount) {
            $account->goal_reached_on = today();
            app(SavingsNotices::class)->goalReached($account);
        }
        if (in_array($type, SavingsTransaction::BY_CLIENT, true)) {
            // Any movement wakes the account, but what leaves in the next days is still looked at by two people.
            // Only a withdrawal ends the watch: two people have agreed to it and the owner was there.
            if ($account->is_dormant) {
                app(SavingsNotices::class)->awake($account);
            }
            if ($account->is_dormant || $account->woken_on) {
                $account->woken_on = $type === 'Withdrawal' ? null : ($account->is_dormant ? today() : $account->woken_on);
            }
            $account->is_dormant = false;
            $account->dormant_date = null;
            $account->inactive_since = null;
        }
        $account->save();

        return $transaction;
    }

    private function postJournal(SavingsTransaction $transaction, ?string $date = null): void
    {
        $transaction->update(['journal_id' => $this->journals->post($this->journals->savings($transaction->load('account.product'), $date))?->id]);
    }
}
