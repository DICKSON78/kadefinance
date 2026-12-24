<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\InterestPosting;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every movement on a savings account: the balance, the transaction, its journal and the
 * audit line are written together or not at all. Rule breaches are \DomainException.
 */
class SavingsService
{
    private const PREFIX = [
        'Deposit' => 'DEP', 'Withdrawal' => 'WDR', 'Interest' => 'INT', 'Loan_Payment' => 'LPY',
        'Loan_Payment_Return' => 'LPR', 'Deposit_Reversal' => 'RVS', 'Withdrawal_Reversal' => 'RVS', 'Opening' => 'OPN',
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

            return $transaction;
        });
    }

    public function withdraw(SavingsAccount $account, float $amount, string $method, ?string $description, int $userId): SavingsTransaction
    {
        return DB::transaction(function () use ($account, $amount, $method, $description, $userId): SavingsTransaction {
            // Checked under a lock so two withdrawals cannot both spend the same balance.
            $account = $this->lockActive($account);
            $this->ensureMayTakeOut($account, $amount);
            $transaction = $this->move($account, 'Withdrawal', $amount, $description ?: 'Savings withdrawal', $userId, ['payment_method' => $method]);
            $this->postJournal($transaction);
            AuditLog::record('WITHDRAW', $account, $account->account_no, 'Withdrawal TZS '.number_format($amount, 2));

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

    /** What the product allows to leave the account, by withdrawal or transfer. Zero means no limit was set. */
    public function ensureMayTakeOut(SavingsAccount $account, float $amount): void
    {
        $product = $account->product;
        $today = $account->transactions()->whereIn('type', ['Withdrawal', 'Transfer_Out'])->whereNull('reversed_at')->whereDate('created_at', today())->get(['amount']);
        $left = (float) $account->balance - $amount;
        $held = (float) $account->held_amount;

        $problem = match (true) {
            $left < 0 => 'Insufficient balance. Balance: TZS '.number_format($account->balance),
            $account->lockedUntil() !== null => 'The savings are locked in until '.$account->lockedUntil()->format('d M Y').'.',
            $left < $held => 'TZS '.number_format($held).' is held on this account'.($account->held_reason ? ': '.$account->held_reason : '').'. At most TZS '.number_format(max(0, $account->balance - $held)).' can be taken out.',
            $left < (float) $product?->min_balance => 'TZS '.number_format($product->min_balance).' must stay in the account. Close the account to take everything out.',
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
        if ((float) $product->interest_rate <= 0) {
            return $nothing('Skipped - product has no interest rate');
        }

        $last = InterestPosting::where('product_id', $product->id)->where('status', 'Posted')->max('period_end');
        $from = $last ? CarbonImmutable::parse($last)->addDay() : ($firstDay ?? $until->subDays(29));
        if ($from->gt($until)) {
            return $nothing('Already posted for this period');
        }

        try {
            return DB::transaction(function () use ($product, $from, $until, $userId): array {
                $count = 0;
                $total = 0.0;

                foreach (SavingsAccount::where('product_id', $product->id)->where('status', 'Active')->orderBy('id')->lazyById(200) as $account) {
                    $account = SavingsAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
                    $interest = $this->interestEarned($account, $product, $from, $until);
                    if ($interest <= 0) {
                        continue;
                    }
                    $transaction = $this->move($account, 'Interest', $interest,
                        "Interest at {$product->interest_rate}% on daily balances, {$from->format('d M Y')} to {$until->format('d M Y')}", $userId);
                    $account->increment('interest_accrued', $interest);
                    $this->postJournal($transaction, $until->toDateString());
                    $count++;
                    $total += $interest;
                }

                InterestPosting::create([
                    'product_id' => $product->id, 'posting_date' => $until->toDateString(),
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

    /**
     * Interest for each day on the balance at the end of that day, so money that came in late
     * or left early earns only for the days it was there.
     */
    public function interestEarned(SavingsAccount $account, SavingsProduct $product, CarbonImmutable $from, CarbonImmutable $until): float
    {
        $minimum = (float) $product->min_balance_for_interest;
        $movements = $account->transactions()->where('created_at', '>=', $from->startOfDay())->orderBy('created_at')->orderBy('id')->get();
        $signed = fn (SavingsTransaction $movement): float => $movement->isCredit() ? (float) $movement->amount : -(float) $movement->amount;

        // Walk back from today's balance: what was there when the period began.
        $balance = (float) $account->balance - $movements->sum($signed);
        $byDay = $movements->groupBy(fn (SavingsTransaction $movement) => $movement->created_at->toDateString());
        $opened = $account->opened_at?->toDateString();
        $sum = 0.0;

        for ($day = $from; $day->lte($until); $day = $day->addDay()) {
            $balance += ($byDay[$day->toDateString()] ?? collect())->sum($signed);
            if ($balance > 0 && $balance >= $minimum && (! $opened || $day->toDateString() >= $opened)) {
                $sum += $balance;
            }
        }

        return round($sum * (float) $product->interest_rate / 100 / ((string) $product->days_in_year === '360' ? 360 : 365), 2);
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
