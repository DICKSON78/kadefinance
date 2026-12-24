<?php

namespace App\Services;

use App\Models\AssetDepreciation;
use App\Models\ChargeApplication;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\FixedDeposit;
use App\Models\Group;
use App\Models\InsurerPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanFundTransaction;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\StaffAdvance;
use App\Models\StaffAdvancePayment;
use App\Models\StatutoryPayment;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\TillSession;
use App\Models\VicobaFundLedger;
use App\Models\VicobaMeeting;
use App\Support\ChartOfAccounts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Turns money movements into balanced, posted journal entries.
 *
 * The draft methods describe a journal without writing anything; post() writes
 * it. Call post() inside the transaction that records the movement, so that a
 * journal failure rolls the movement back too. Interest is recognised when it
 * is received (cash basis).
 *
 * @phpstan-type Line array{account: string, override?: int|null, debit: float, credit: float, memo: string}
 * @phpstan-type Draft array{type: string, id: int, institution_id: int|null, branch_id: int|null, date: string, description: string, created_by: int|null, loan_id: int|null, client_id: int|null, lines: list<Line>}
 */
class JournalPoster
{
    public const CASH = '1000';

    public const BANK = '1100';

    public const MOBILE_MONEY = '1400';

    public const LOANS_PORTFOLIO = '1500';

    public const LOAN_LOSS_PROVISION = '1510';

    public const VICOBA_LOANS = '1520';

    public const CLIENT_SAVINGS = '2000';

    public const FIXED_DEPOSITS = '2100';

    public const RECURRING_DEPOSITS = '2200';

    public const ACCOUNTS_PAYABLE = '2300';

    public const SUPPLIERS_PAYABLE = '2310';

    public const SALARIES_PAYABLE = '2350';

    public const TAX_PAYABLE = '2500';

    public const BANK_LOANS = '2600';

    public const VICOBA_SOCIAL_FUND = '2700';

    public const VICOBA_SHARES = '2710';

    public const VICOBA_SURPLUS = '2720';

    public const PREMIUMS_PAYABLE = '2800';

    public const SHARE_CAPITAL = '3000';

    public const CAPITAL_RESERVE = '3300';

    public const OPENING_BALANCES = '3900';

    public const INTEREST_INCOME = '4000';

    public const PENALTY_INCOME = '4100';

    public const PROCESSING_FEE_INCOME = '4200';

    public const INSURANCE_FEE_INCOME = '4300';

    public const INTEREST_ON_DEPOSITS = '5000';

    public const SALARIES = '5100';

    public const INSURANCE_CLAIMS = '6150';

    public const FIXED_ASSETS = '1700';

    public const ACCUMULATED_DEPRECIATION = '1800';

    public const STAFF_ADVANCES = '1950';

    public const DISPOSAL_GAIN = '4700';

    public const DEPRECIATION = '5600';

    public const DISPOSAL_LOSS = '6800';

    public const CASH_DIFFERENCES = '6850';

    /** Payment method of a loan settled by the institution's own insurance cover. */
    public const OWN_COVER = 'Insurance';

    /** Payment method of a loan paid out of the client's own savings. */
    public const FROM_SAVINGS = 'Savings';

    /** Payment method of a loan cleared by a new loan of the same client. */
    public const TOP_UP = 'Top_Up';

    /** Journals that mirror a movement. They are corrected through that movement, never by hand. */
    public const AUTOMATIC_TYPES = [
        'loan_disbursement', 'loan_repayment', 'loan_repayment_reversal', 'loan_write_off', 'loan_restructure',
        'savings_deposit', 'savings_withdrawal', 'savings_interest', 'savings_reversal',
        'fixed_deposit_open', 'fixed_deposit_close', 'fixed_deposit_renewal',
        'recurring_deposit_payment', 'recurring_deposit_close',
        'payroll_salary', 'payroll_payment', 'loan_fund',
        'expense', 'expense_reversal', 'charge', 'insurer_payment',
        'staff_advance', 'staff_advance_payment', 'asset_purchase', 'asset_depreciation', 'asset_disposal', 'till_difference', 'statutory_payment',
        'supplier_bill', 'supplier_bill_reversal', 'supplier_payment', 'opening_loan', 'opening_savings',
        'vicoba_meeting', 'vicoba_meeting_reversal', 'vicoba_social_payout', 'vicoba_adjustment', 'vicoba_shareout',
        'ins_premium', 'ins_treaty', 'ins_receipt', 'ins_receipt_reversal', 'ins_claim', 'ins_settlement', 'ins_closing',
    ];

    /**
     * Post a draft. Posting the same movement twice returns the first journal.
     *
     * @param  Draft  $draft
     */
    public function post(array $draft): ?JournalEntry
    {
        $lines = $this->nonZeroLines($draft);

        if ($lines === []) {
            return null;
        }

        if (! $draft['institution_id']) {
            throw new \RuntimeException("Cannot post {$draft['type']} #{$draft['id']}: it does not belong to an institution.");
        }

        if (! $this->isBalanced($draft)) {
            throw new \RuntimeException("Cannot post {$draft['type']} #{$draft['id']}: debits and credits do not match.");
        }

        return DB::transaction(function () use ($draft, $lines) {
            $existing = $this->existing($draft['type'], $draft['id']);
            if ($existing) {
                return $existing;
            }

            $entry = JournalEntry::create([
                'journal_no' => 'JE-'.date('Y').'-'.str_pad((JournalEntry::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'entry_date' => $draft['date'],
                'description' => $draft['description'],
                'reference_type' => $draft['type'],
                'reference_id' => $draft['id'],
                'status' => 'Posted',
                'created_by' => $draft['created_by'],
                'institution_id' => $draft['institution_id'],
                'branch_id' => $draft['branch_id'],
            ]);

            foreach ($lines as $line) {
                JournalEntryLine::create([
                    'journal_id' => $entry->id,
                    'coa_id' => $this->accountId($draft['institution_id'], $line['account'], $line['override'] ?? null),
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                    'loan_id' => $draft['loan_id'],
                    'client_id' => $draft['client_id'],
                ]);
            }

            return $entry;
        });
    }

    public function existing(string $type, int $id): ?JournalEntry
    {
        return JournalEntry::withoutGlobalScopes()
            ->where('reference_type', $type)
            ->where('reference_id', $id)
            ->first();
    }

    /** @param  Draft  $draft */
    public function isBalanced(array $draft): bool
    {
        $lines = $this->nonZeroLines($draft);

        foreach ($lines as $line) {
            if ($line['debit'] < 0 || $line['credit'] < 0) {
                return false;
            }
        }

        return $this->cents(array_sum(array_column($lines, 'debit')))
            === $this->cents(array_sum(array_column($lines, 'credit')));
    }

    /** @return Draft */
    public function disbursement(Loan $loan, string $method = 'Cash'): array
    {
        $gross = (float) ($loan->disbursed_amount ?? $loan->approved_amount);
        $processing = (float) $loan->processing_fee;
        $insurance = (float) $loan->insurance_fee;
        $product = $loan->product;
        $charges = $loan->charges()->with('charge')->get();

        return $this->loanDraft($loan, 'loan_disbursement', $loan->id, $loan->disbursement_date->toDateString(), 'Loan disbursement '.$loan->loan_no, $loan->disbursed_by, [
            $this->debit(self::LOANS_PORTFOLIO, $gross, 'Loan principal disbursed', $product?->coa_loan_receivable),
            $this->credit($this->cashAccount($method), $gross - $loan->deductions(), 'Net amount paid to client', $this->ownCash($method, $product?->coa_cash_account)),
            $this->credit(self::ACCOUNTS_PAYABLE, (float) $loan->refinanced_amount, 'Kept to clear '.$loan->refinances?->loan_no),
            $this->credit(self::PROCESSING_FEE_INCOME, $processing, 'Processing fee', $product?->coa_fee_income),
            $this->credit(self::PREMIUMS_PAYABLE, (float) $loan->insurance_premium, 'Premium owed to the insurer'),
            $this->credit(self::INSURANCE_FEE_INCOME, $insurance - (float) $loan->insurance_premium, 'Insurance fee'),
            ...$charges->map(fn (ChargeApplication $application) => $this->chargeIncome($application))->all(),
        ]);
    }

    /**
     * @param  float  $excess  Amount received above what the client owed, held as a payable.
     * @return Draft
     */
    public function repayment(Loan $loan, LoanRepayment $repayment, float $excess = 0): array
    {
        $product = $loan->product;

        return $this->loanDraft($loan, 'loan_repayment', $repayment->id, $repayment->payment_date->toDateString(), 'Loan repayment '.$repayment->payment_no.' - '.$loan->loan_no, $repayment->created_by, [
            // Under the institution's own cover no money comes in: the claim is its expense.
            match ($repayment->payment_method) {
                self::OWN_COVER => $this->debit(self::INSURANCE_CLAIMS, (float) $repayment->amount, 'Claim under own cover'),
                self::FROM_SAVINGS => $this->debit(self::CLIENT_SAVINGS, (float) $repayment->amount, 'Paid from savings', $repayment->savingsTransaction?->account?->product?->coa_liability),
                self::TOP_UP => $this->debit(self::ACCOUNTS_PAYABLE, (float) $repayment->amount, 'Cleared by a new loan'),
                default => $this->debit($this->cashAccount($repayment->payment_method), (float) $repayment->amount, 'Repayment received', $this->ownCash($repayment->payment_method, $product?->coa_cash_account)),
            },
            $this->credit(self::LOANS_PORTFOLIO, (float) $repayment->principal, 'Principal repaid', $product?->coa_loan_receivable),
            // Closing a loan early can hand back interest that was paid in advance.
            $repayment->interest < 0
                ? $this->debit(self::INTEREST_INCOME, -(float) $repayment->interest, 'Unearned interest returned', $product?->coa_interest_income)
                : $this->credit(self::INTEREST_INCOME, (float) $repayment->interest, 'Interest received', $product?->coa_interest_income),
            $this->credit(self::PENALTY_INCOME, (float) $repayment->penalty, 'Penalty received', $product?->coa_penalty_income),
            $this->credit(self::PROCESSING_FEE_INCOME, (float) $repayment->fees, 'Fees received', $product?->coa_fee_income),
            $this->credit(self::ACCOUNTS_PAYABLE, $excess, 'Overpayment owed to client'),
        ]);
    }

    /**
     * The mirror image of a posted journal, dated today so closed periods stay as reported.
     *
     * @return Draft
     */
    public function reversal(JournalEntry $original, string $type, int $id, string $reason, ?int $createdBy): array
    {
        $lines = $original->lines()->withoutGlobalScopes()->get();

        return [
            'type' => $type,
            'id' => $id,
            'institution_id' => $original->institution_id,
            'branch_id' => $original->branch_id,
            'date' => today()->toDateString(),
            'description' => 'Reversal of '.$original->journal_no.' - '.$reason,
            'created_by' => $createdBy,
            'loan_id' => $lines->first()?->loan_id,
            'client_id' => $lines->first()?->client_id,
            'lines' => $lines->map(fn (JournalEntryLine $line) => [
                'account' => '', 'override' => $line->coa_id,
                'debit' => (float) $line->credit, 'credit' => (float) $line->debit, 'memo' => 'Reversal: '.$line->memo,
            ])->all(),
        ];
    }

    /** @return Draft */
    public function writeOff(Loan $loan, float $principal, ?int $createdBy): array
    {
        return $this->loanDraft($loan, 'loan_write_off', $loan->id, ($loan->written_off_at ?? now())->toDateString(), 'Write-off '.$loan->loan_no.' - '.$loan->write_off_reason, $createdBy, [
            $this->debit(self::LOAN_LOSS_PROVISION, $principal, 'Write-off charged to loan loss provision'),
            $this->credit(self::LOANS_PORTFOLIO, $principal, 'Loans portfolio reduced by write-off', $loan->product?->coa_loan_receivable),
        ]);
    }

    /** @return Draft */
    public function forgiveness(Loan $loan, LoanRestructure $restructure): array
    {
        $amount = (float) $restructure->arrears_forgiven;

        return $this->loanDraft($loan, 'loan_restructure', $restructure->id, $restructure->approved_at->toDateString(), 'Principal forgiven on restructure '.$loan->loan_no, $restructure->created_by, [
            $this->debit(self::LOAN_LOSS_PROVISION, $amount, 'Principal forgiven'),
            $this->credit(self::LOANS_PORTFOLIO, $amount, 'Loans portfolio reduced by forgiveness', $loan->product?->coa_loan_receivable),
        ]);
    }

    /**
     * Deposit, withdrawal or interest on a savings account.
     *
     * @return Draft
     */
    public function savings(SavingsTransaction $transaction, ?string $date = null): array
    {
        $account = $transaction->account;
        $product = $account->product;
        $amount = (float) $transaction->amount;

        $cashCode = $this->cashAccount($transaction->payment_method);
        $ownCash = $this->ownCash($transaction->payment_method, $product?->coa_cash_account);
        $cash = fn (bool $in): array => $in
            ? $this->debit($cashCode, $amount, 'Money received', $ownCash)
            : $this->credit($cashCode, $amount, 'Money paid out', $ownCash);

        [$type, $lines] = match ($transaction->type) {
            'Deposit' => ['savings_deposit', [
                $cash(true),
                $this->credit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability),
            ]],
            'Withdrawal' => ['savings_withdrawal', [
                $this->debit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability),
                $cash(false),
            ]],
            'Interest' => ['savings_interest', [
                $this->debit(self::INTEREST_ON_DEPOSITS, $amount, 'Savings interest - '.$account->account_no, $product?->coa_interest_expense),
                $this->credit(self::CLIENT_SAVINGS, $amount, 'Savings interest accrued - '.$account->account_no, $product?->coa_liability),
            ]],
        };

        return [
            'type' => $type,
            'id' => $transaction->id,
            'institution_id' => $account->institution_id,
            'branch_id' => $account->branch_id,
            'date' => $date ?? $transaction->created_at->toDateString(),
            'description' => 'Savings '.strtolower($transaction->type).' '.$transaction->reference.' - '.$account->account_no,
            'created_by' => $transaction->created_by,
            'loan_id' => null,
            'client_id' => $account->client_id,
            'lines' => $lines,
        ];
    }

    /** @return Draft */
    public function fixedDepositOpened(FixedDeposit $deposit): array
    {
        $amount = (float) $deposit->principal_amount;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_open', $deposit->start_date->toDateString(), 'Fixed deposit opened ', [
            $this->debit(self::CASH, $amount, 'Cash received'),
            $this->credit(self::FIXED_DEPOSITS, $amount, 'Fixed deposit principal'),
        ]);
    }

    /** @return Draft */
    public function fixedDepositClosed(FixedDeposit $deposit): array
    {
        $amount = (float) $deposit->principal_amount;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_close', ($deposit->closed_date ?? now())->toDateString(), 'Fixed deposit closed ', [
            $this->debit(self::FIXED_DEPOSITS, $amount, 'Fixed deposit principal returned'),
            $this->debit(self::INTEREST_ON_DEPOSITS, (float) $deposit->interest_paid, 'Interest paid on fixed deposit'),
            $this->credit(self::CASH, $amount + (float) $deposit->interest_paid, 'Cash paid out'),
        ]);
    }

    /**
     * Interest added to the principal when a matured deposit rolls over.
     *
     * @return Draft
     */
    public function fixedDepositRenewed(FixedDeposit $deposit): array
    {
        $interest = (float) $deposit->interest_paid;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_renewal', $deposit->closed_date->toDateString(), 'Fixed deposit renewed ', [
            $this->debit(self::INTEREST_ON_DEPOSITS, $interest, 'Interest on matured fixed deposit'),
            $this->credit(self::FIXED_DEPOSITS, $interest, 'Interest added to principal'),
        ]);
    }

    /** @return Draft */
    public function recurringDepositPayment(RecurringDeposit $deposit, RecurringDepositInstallment $installment, ?int $createdBy): array
    {
        $amount = (float) $installment->amount;

        return $this->depositDraft($deposit, 'recurring_deposit_payment', $installment->id, $installment->paid_date->toDateString(), 'Recurring deposit '.$deposit->deposit_no.' installment '.$installment->installment_no, $createdBy, [
            $this->debit(self::CASH, $amount, 'Cash received'),
            $this->credit(self::RECURRING_DEPOSITS, $amount, 'Recurring deposit contribution'),
        ]);
    }

    /** @return Draft */
    public function recurringDepositClosed(RecurringDeposit $deposit, float $principal, ?int $createdBy): array
    {
        $interest = (float) $deposit->interest_paid;

        return $this->depositDraft($deposit, 'recurring_deposit_close', $deposit->id, $deposit->closed_date->toDateString(), 'Recurring deposit closed '.$deposit->deposit_no, $createdBy, [
            $this->debit(self::RECURRING_DEPOSITS, $principal, 'Contributions returned'),
            $this->debit(self::INTEREST_ON_DEPOSITS, $interest, 'Interest paid on recurring deposit'),
            $this->credit(self::CASH, $principal + $interest, 'Cash paid out'),
        ]);
    }

    /**
     * An approved salary: the full cost is an expense, and what is owed to the
     * employee, the tax authority and the funds is a debt until it is paid.
     *
     * @return Draft
     */
    public function salaryApproved(PayrollSalary $salary, ?int $createdBy): array
    {
        $items = $salary->breakdowns()->with('payhead')->get();
        $owed = $items->whereIn('type', ['Deduction', 'Statutory'])->map(fn ($item) => $this->credit(
            $item->advance_id !== null ? self::STAFF_ADVANCES : $this->withheldFor($item->payhead?->category),
            (float) $item->amount, $item->payhead_name, $item->payhead?->coa_id,
        ));

        return $this->salaryDraft($salary, 'payroll_salary', today()->toDateString(), 'Salary for ', $createdBy, [
            $this->debit(self::SALARIES, (float) $salary->gross_pay, 'Gross salary'),
            $this->debit(self::SALARIES, (float) $items->where('type', 'Statutory')->sum('amount'), 'Employer contributions'),
            ...$owed->values()->all(),
            $this->credit(self::SALARIES_PAYABLE, (float) $salary->net_pay, 'Net salary owed'),
        ]);
    }

    /** Where money kept back from salaries waits until it is handed over. */
    private function withheldFor(?string $category): string
    {
        return $category === 'stat-paye' ? self::TAX_PAYABLE : self::ACCOUNTS_PAYABLE;
    }

    /**
     * PAYE, NSSF and the other contributions of a month handed over.
     *
     * @param  Collection<int, PayrollPayhead>  $payheads  Keyed by category: some have an account of their own.
     * @return Draft
     */
    public function statutoryPayment(StatutoryPayment $payment, Collection $payheads): array
    {
        return $this->draft('statutory_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), 'Statutory payment '.strtoupper($payment->body).' for '.$payment->payroll_month, $payment->created_by, [
            ...collect($payment->amounts)->map(fn ($amount, string $category) => $this->debit($this->withheldFor($category), (float) $amount, $payheads->get($category)?->name ?? $category, $payheads->get($category)?->coa_id))->values()->all(),
            $this->credit($this->cashAccount($payment->payment_method), (float) $payment->amount, 'Paid out'),
        ]);
    }

    /**
     * What a cashier's count was short or over, so the books show the money that is really there.
     *
     * @return Draft
     */
    public function tillDifference(TillSession $session): array
    {
        $over = (float) $session->difference;

        return $this->draft('till_difference', $session->id, $session->institution_id, $session->branch_id, $session->closed_at->toDateString(), ($over < 0 ? 'Cash short' : 'Cash over').' in the till of '.$session->user->name, $session->user_id, $over < 0
            ? [$this->debit(self::CASH_DIFFERENCES, -$over, 'Cash short'), $this->credit(self::CASH, -$over, 'Cash short')]
            : [$this->debit(self::CASH, $over, 'Cash over'), $this->credit(self::CASH_DIFFERENCES, $over, 'Cash over')]);
    }

    /** @return Draft */
    public function salaryPaid(PayrollSalary $salary, ?int $createdBy): array
    {
        return $this->salaryDraft($salary, 'payroll_payment', $salary->payment_date->toDateString(), 'Salary paid for ', $createdBy, [
            $this->debit(self::SALARIES_PAYABLE, (float) $salary->net_pay, 'Net salary owed'),
            $this->credit($salary->payment_mode === 'Cash' ? self::CASH : $this->cashAccount($salary->payment_mode === 'Mobile Money' ? 'Mobile_Money' : 'Bank'), (float) $salary->net_pay, 'Net salary paid'),
        ]);
    }

    /**
     * Money that enters or leaves the lending fund from outside. Moving the
     * institution's own cash into the fund changes nothing in the books.
     *
     * @return Draft
     */
    public function loanFundMovement(LoanFundTransaction $transaction, string $source): array
    {
        $account = $transaction->account;
        $amount = $source === 'internal' ? 0.0 : (float) $transaction->amount;
        $origin = match ($source) {
            'share_capital', 'investments' => self::SHARE_CAPITAL,
            'bank', 'external_funding' => self::BANK_LOANS,
            'donor', 'grants' => self::CAPITAL_RESERVE,
            default => self::ACCOUNTS_PAYABLE,
        };
        $lines = $transaction->type === 'Deposit'
            ? [$this->debit(self::BANK, $amount, 'Funds received'), $this->credit($origin, $amount, 'Lending funds')]
            : [$this->debit($origin, $amount, 'Lending funds returned'), $this->credit(self::BANK, $amount, 'Funds paid out')];

        return $this->draft('loan_fund', $transaction->id, $account->institution_id, $account->branch_id,
            $transaction->transaction_date->toDateString(), "Loan fund {$account->account_no}: {$transaction->type}", $transaction->created_by, $lines);
    }

    /**
     * The groups' money is held for their members, so it is a debt of the
     * institution and never its own capital, loans or income.
     *
     * @param  array{shares: float, social: float, fine: float, repay: float, disb: float}  $totals
     * @return Draft
     */
    public function vicobaMeeting(VicobaMeeting $meeting, Group $group, array $totals, float $principalRepaid, ?int $createdBy): array
    {
        $cash = $totals['shares'] + $totals['social'] + $totals['fine'] + $totals['repay'] - $totals['disb'];

        return $this->vicobaDraft($group, 'vicoba_meeting', $meeting->id, $meeting->meeting_date->toDateString(), "VICOBA meeting {$meeting->meeting_no}", $createdBy, [
            $cash >= 0 ? $this->debit(self::CASH, $cash, 'Net cash collected') : $this->credit(self::CASH, -$cash, 'Net cash paid out'),
            $this->debit(self::VICOBA_LOANS, $totals['disb'], 'Group loans given'),
            $this->credit(self::VICOBA_LOANS, $principalRepaid, 'Group loans repaid'),
            $this->credit(self::VICOBA_SURPLUS, $totals['repay'] - $principalRepaid, 'Interest for the group'),
            $this->credit(self::VICOBA_SHARES, $totals['shares'], 'Shares bought'),
            $this->credit(self::VICOBA_SOCIAL_FUND, $totals['social'] + $totals['fine'], 'Social fund and fines'),
        ]);
    }

    /** @return Draft */
    public function vicobaSocialPayout(VicobaFundLedger $entry, Group $group, ?int $createdBy): array
    {
        return $this->vicobaDraft($group, 'vicoba_social_payout', $entry->id, today()->toDateString(), 'VICOBA social fund payout', $createdBy, [
            $this->debit(self::VICOBA_SOCIAL_FUND, (float) $entry->amount, 'Social fund paid out'),
            $this->credit(self::CASH, (float) $entry->amount, 'Cash paid out'),
        ]);
    }

    /** @return Draft */
    public function vicobaAdjustment(VicobaFundLedger $entry, Group $group, string $fund, ?int $createdBy): array
    {
        $account = $fund === 'social_fund' ? self::VICOBA_SOCIAL_FUND : self::VICOBA_SURPLUS;
        $amount = (float) $entry->amount;

        return $this->vicobaDraft($group, 'vicoba_adjustment', $entry->id, today()->toDateString(), 'VICOBA fund adjustment', $createdBy, $entry->direction === 'in'
            ? [$this->debit(self::CASH, $amount, $entry->note), $this->credit($account, $amount, $entry->note)]
            : [$this->debit($account, $amount, $entry->note), $this->credit(self::CASH, $amount, $entry->note)]);
    }

    /** @return Draft */
    public function vicobaShareOut(VicobaFundLedger $entry, Group $group, float $shares, float $surplus, ?int $createdBy): array
    {
        return $this->vicobaDraft($group, 'vicoba_shareout', $entry->id, today()->toDateString(), "VICOBA share-out, cycle {$group->cycle_number}", $createdBy, [
            $this->debit(self::VICOBA_SHARES, $shares, 'Shares returned to members'),
            $this->debit(self::VICOBA_SURPLUS, $surplus, 'Surplus shared out'),
            $this->credit(self::CASH, $shares + $surplus, 'Cash paid out'),
        ]);
    }

    /**
     * Money spent, or a debt such as tax or social security paid off.
     *
     * @return Draft
     */
    public function expense(Expense $expense): array
    {
        return $this->draft('expense', $expense->id, $expense->institution_id, $expense->branch_id, $expense->expense_date->toDateString(), 'Expense: '.$expense->description, $expense->created_by, [
            $this->debit('', (float) $expense->amount, $expense->description, $expense->coa_id),
            $this->credit($this->cashAccount($expense->payment_method), (float) $expense->amount, $expense->payee ? 'Paid to '.$expense->payee : 'Paid out'),
        ]);
    }

    /**
     * A supplier's bill is a cost when it arrives and a debt until it is paid.
     *
     * @return Draft
     */
    public function supplierBill(SupplierBill $bill): array
    {
        return $this->draft('supplier_bill', $bill->id, $bill->institution_id, $bill->branch_id, $bill->bill_date->toDateString(), "Bill {$bill->bill_no}, {$bill->supplier}: {$bill->description}", $bill->created_by, [
            $this->debit('', (float) $bill->amount, $bill->description, $bill->coa_id),
            $this->credit(self::SUPPLIERS_PAYABLE, (float) $bill->amount, 'Owed to '.$bill->supplier),
        ]);
    }

    /** @return Draft */
    public function supplierPayment(SupplierPayment $payment): array
    {
        $bill = $payment->bill;

        return $this->draft('supplier_payment', $payment->id, $payment->institution_id, $bill->branch_id, $payment->paid_on->toDateString(), "Bill {$bill->bill_no} paid, {$bill->supplier}", $payment->created_by, [
            $this->debit(self::SUPPLIERS_PAYABLE, (float) $payment->amount, 'Paid to '.$bill->supplier),
            $this->credit($this->cashAccount($payment->payment_method), (float) $payment->amount, 'Paid to '.$bill->supplier),
        ]);
    }

    /**
     * A loan brought over from another system: no money moves, only what is still owed comes into the books.
     *
     * @return Draft
     */
    public function openingLoan(Loan $loan, float $amount, string $date, ?int $createdBy): array
    {
        return $this->loanDraft($loan, 'opening_loan', $loan->id, $date, 'Opening balance of loan '.$loan->loan_no, $createdBy, [
            $this->debit(self::LOANS_PORTFOLIO, $amount, 'Principal still owed', $loan->product?->coa_loan_receivable),
            $this->credit(self::OPENING_BALANCES, $amount, 'Brought over'),
        ]);
    }

    /** @return Draft */
    public function openingSavings(SavingsTransaction $transaction, string $date): array
    {
        $account = $transaction->account;
        $amount = (float) $transaction->amount;

        return [
            ...$this->draft('opening_savings', $transaction->id, $account->institution_id, $account->branch_id, $date, 'Opening balance of savings '.$account->account_no, $transaction->created_by, [
                $this->debit(self::OPENING_BALANCES, $amount, 'Brought over'),
                $this->credit(self::CLIENT_SAVINGS, $amount, 'Client savings', $account->product?->coa_liability),
            ]),
            'client_id' => $account->client_id,
        ];
    }

    /**
     * A charge added by staff: paid in money on a loan, taken from the balance of a savings account.
     *
     * @return Draft
     */
    public function charge(ChargeApplication $application, Loan|SavingsAccount $on): array
    {
        $from = $on instanceof Loan
            ? $this->debit($this->cashAccount($application->payment_method), (float) $application->amount, 'Charge received')
            : $this->debit(self::CLIENT_SAVINGS, (float) $application->amount, 'Charge taken from savings', $on->product?->coa_liability);

        return [
            ...$this->draft('charge', $application->id, $on->institution_id, $on->branch_id, $application->collected_at->toDateString(), $application->charge->name.' - '.($on instanceof Loan ? $on->loan_no : $on->account_no), $application->created_by, [
                $from, $this->chargeIncome($application),
            ]),
            'loan_id' => $on instanceof Loan ? $on->id : null,
            'client_id' => $on->client_id,
        ];
    }

    /** @return Draft */
    public function insurerPayment(InsurerPayment $payment): array
    {
        return $this->draft('insurer_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), 'Premiums paid to '.$payment->insurer->name, $payment->created_by, [
            $this->debit(self::PREMIUMS_PAYABLE, (float) $payment->amount, 'Premiums handed over'),
            $this->credit($this->cashAccount($payment->payment_method), (float) $payment->amount, 'Paid to '.$payment->insurer->name),
        ]);
    }

    /** @return Draft */
    public function staffAdvance(StaffAdvance $advance): array
    {
        return $this->draft('staff_advance', $advance->id, $advance->institution_id, $advance->employee->branch_id, $advance->paid_on->toDateString(), 'Salary advance to '.$advance->employee->full_name, $advance->decided_by, [
            $this->debit(self::STAFF_ADVANCES, (float) $advance->amount, 'Owed by the employee'),
            $this->credit($this->cashAccount($advance->payment_method), (float) $advance->amount, 'Advance paid out'),
        ]);
    }

    /** @return Draft */
    public function staffAdvancePayment(StaffAdvancePayment $payment): array
    {
        $employee = $payment->advance->employee;

        return $this->draft('staff_advance_payment', $payment->id, $payment->institution_id, $employee->branch_id, $payment->paid_on->toDateString(), 'Advance paid back by '.$employee->full_name, $payment->created_by, [
            $this->debit($this->cashAccount($payment->payment_method), (float) $payment->amount, 'Received from the employee'),
            $this->credit(self::STAFF_ADVANCES, (float) $payment->amount, 'Advance paid back'),
        ]);
    }

    /**
     * An asset bought now. One that was already in the books when it was registered moves no money.
     *
     * @return Draft
     */
    public function assetPurchase(FixedAsset $asset): array
    {
        $cost = $asset->payment_method === null ? 0.0 : (float) $asset->cost;

        return $this->assetDraft($asset, 'asset_purchase', $asset->id, $asset->purchased_on->toDateString(), 'Bought ', $asset->created_by, [
            $this->debit(self::FIXED_ASSETS, $cost, $asset->name),
            $this->credit($this->cashAccount($asset->payment_method), $cost, 'Paid for '.$asset->name),
        ]);
    }

    /** @return Draft */
    public function assetDepreciation(AssetDepreciation $depreciation, string $date): array
    {
        return $this->assetDraft($depreciation->asset, 'asset_depreciation', $depreciation->id, $date, "Depreciation {$depreciation->month}: ", $depreciation->created_by, [
            $this->debit(self::DEPRECIATION, (float) $depreciation->amount, 'Depreciation'),
            $this->credit(self::ACCUMULATED_DEPRECIATION, (float) $depreciation->amount, 'Depreciation'),
        ]);
    }

    /** @return Draft */
    public function assetDisposal(FixedAsset $asset, ?int $createdBy): array
    {
        $proceeds = (float) $asset->disposal_proceeds;
        $result = round($proceeds - $asset->bookValue(), 2);

        return $this->assetDraft($asset, 'asset_disposal', $asset->id, $asset->disposed_on->toDateString(), 'Disposal of ', $createdBy, [
            $this->debit(self::ACCUMULATED_DEPRECIATION, $asset->accumulated(), 'Depreciation taken off the books'),
            $this->debit($this->cashAccount($asset->disposal_method), $proceeds, 'Received for '.$asset->name),
            $result < 0 ? $this->debit(self::DISPOSAL_LOSS, -$result, 'Loss on disposal') : $this->credit(self::DISPOSAL_GAIN, $result, 'Gain on disposal'),
            $this->credit(self::FIXED_ASSETS, (float) $asset->cost, $asset->name),
        ]);
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function assetDraft(FixedAsset $asset, string $type, int $id, string $date, string $description, ?int $createdBy, array $lines): array
    {
        return $this->draft($type, $id, $asset->institution_id, $asset->branch_id, $date, $description.$asset->name." ({$asset->asset_no})", $createdBy, $lines);
    }

    /** @return Line */
    private function chargeIncome(ChargeApplication $application): array
    {
        $charge = $application->charge;

        return $this->credit($charge->is_penalty ? self::PENALTY_INCOME : self::PROCESSING_FEE_INCOME, (float) $application->amount, $charge->name, $charge->income_account_id);
    }

    /** A product's own cash account holds cash only; bank and mobile money stay in theirs. */
    private function ownCash(?string $method, ?int $account): ?int
    {
        return $this->cashAccount($method) === self::CASH ? $account : null;
    }

    private function cashAccount(?string $method): string
    {
        return match ($method) {
            'Bank' => self::BANK,
            'Mobile_Money', 'Clickpesa' => self::MOBILE_MONEY,
            default => self::CASH,
        };
    }

    /** Use the product's own account when it belongs to the institution, else the standard one. */
    private function accountId(int $institutionId, string $code, ?int $override): int
    {
        $accounts = fn () => Coa::withoutGlobalScopes()->where('institution_id', $institutionId);

        if ($override && $accounts()->whereKey($override)->exists()) {
            return $override;
        }

        $id = $accounts()->where('code', $code)->value('id');

        if (! $id) {
            ChartOfAccounts::ensureFor($institutionId);
            $id = $accounts()->where('code', $code)->value('id');
        }

        return $id;
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function salaryDraft(PayrollSalary $salary, string $type, string $date, string $description, ?int $createdBy, array $lines): array
    {
        $employee = $salary->employee;

        return $this->draft($type, $salary->id, $employee->institution_id, $employee->branch_id, $date, "{$description}{$salary->payroll_month}: {$employee->full_name}", $createdBy, $lines);
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function vicobaDraft(Group $group, string $type, int $id, string $date, string $description, ?int $createdBy, array $lines): array
    {
        return $this->draft($type, $id, $group->institution_id, $group->branch_id, $date, "{$description}: {$group->name}", $createdBy, $lines);
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function draft(string $type, int $id, ?int $institutionId, ?int $branchId, string $date, string $description, ?int $createdBy, array $lines): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'date' => $date,
            'description' => $description,
            'created_by' => $createdBy,
            'loan_id' => null,
            'client_id' => null,
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function loanDraft(Loan $loan, string $type, int $id, string $date, string $description, ?int $createdBy, array $lines): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'institution_id' => $loan->institution_id,
            'branch_id' => $loan->branch_id,
            'date' => $date,
            'description' => $description,
            'created_by' => $createdBy,
            'loan_id' => $loan->id,
            'client_id' => $loan->client_id,
            'lines' => $lines,
        ];
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function fixedDepositDraft(FixedDeposit $deposit, string $type, string $date, string $description, array $lines): array
    {
        return $this->depositDraft($deposit, $type, $deposit->id, $date, $description.$deposit->deposit_no, $type === 'fixed_deposit_open' ? $deposit->created_by : (Auth::id() ?? $deposit->created_by), $lines);
    }

    /**
     * @param  list<Line>  $lines
     * @return Draft
     */
    private function depositDraft(FixedDeposit|RecurringDeposit $deposit, string $type, int $id, string $date, string $description, ?int $createdBy, array $lines): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'institution_id' => $deposit->institution_id,
            'branch_id' => $deposit->branch_id,
            'date' => $date,
            'description' => $description,
            'created_by' => $createdBy,
            'loan_id' => null,
            'client_id' => $deposit->client_id,
            'lines' => $lines,
        ];
    }

    /** @return Line */
    private function debit(string $account, float $amount, string $memo, ?int $override = null): array
    {
        return ['account' => $account, 'override' => $override, 'debit' => round($amount, 2), 'credit' => 0.0, 'memo' => $memo];
    }

    /** @return Line */
    private function credit(string $account, float $amount, string $memo, ?int $override = null): array
    {
        return ['account' => $account, 'override' => $override, 'debit' => 0.0, 'credit' => round($amount, 2), 'memo' => $memo];
    }

    /**
     * @param  Draft  $draft
     * @return list<Line>
     */
    private function nonZeroLines(array $draft): array
    {
        return array_values(array_filter($draft['lines'], fn (array $line) => $line['debit'] != 0 || $line['credit'] != 0));
    }

    private function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }
}
