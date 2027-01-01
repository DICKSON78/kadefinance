<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\AssetDepreciation;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\BranchTransfer;
use App\Models\ChargeApplication;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\ClientRefund;
use App\Models\Coa;
use App\Models\CollateralSale;
use App\Models\Dividend;
use App\Models\DividendLine;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\FixedDeposit;
use App\Models\GatewayPayout;
use App\Models\Group;
use App\Models\InsurerPayment;
use App\Models\InterestTaxPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanFundTransaction;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\LoanTransfer;
use App\Models\MoneyMove;
use App\Models\OriginatorPayment;
use App\Models\PartnerClaim;
use App\Models\PartnerPayment;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\PrepaidRelease;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\ReferralReward;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use App\Models\StaffAdvance;
use App\Models\StaffAdvancePayment;
use App\Models\StatutoryPayment;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\TaxPayment;
use App\Models\TillSession;
use App\Models\VicobaMeeting;
use App\Models\WithheldTax;
use App\Models\YearClosing;
use App\Support\ChartOfAccounts;
use Illuminate\Support\Carbon;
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

    /** Where the groups keep their money. It is theirs, so no till and no bank reconciliation of the institution looks at it. */
    public const VICOBA_PLACES = ['box' => '1521', 'bank' => '1522', 'mobile' => '1523'];

    /** In the words of a journal about money of a group that came by phone into the account of the institution. */
    public const VICOBA_WITH_US = 'kept with us';

    public const CLIENT_SAVINGS = '2000';

    public const FIXED_DEPOSITS = '2100';

    public const RECURRING_DEPOSITS = '2200';

    public const ACCOUNTS_PAYABLE = '2300';

    public const SUPPLIERS_PAYABLE = '2310';

    public const SALARIES_PAYABLE = '2350';

    public const TAX_PAYABLE = '2500';

    public const BANK_LOANS = '2600';

    public const PARTNERS_PAYABLE = '2650';

    public const COMMISSIONS_OWED = '2670';

    public const LOSS_COVER_HELD = '2680';

    public const LOAN_COMMISSIONS = '5750';

    public const VICOBA_SOCIAL_FUND = '2700';

    public const VICOBA_SHARES = '2710';

    public const VICOBA_SURPLUS = '2720';

    public const VICOBA_BORROWED = '2730';

    public const PREMIUMS_PAYABLE = '2800';

    public const SHARE_CAPITAL = '3000';

    public const CAPITAL_RESERVE = '3300';

    public const OPENING_BALANCES = '3900';

    public const INTEREST_INCOME = '4000';

    public const PENALTY_INCOME = '4100';

    public const PROCESSING_FEE_INCOME = '4200';

    public const INSURANCE_FEE_INCOME = '4300';

    public const MARKETING = '5700';

    public const INTEREST_ON_DEPOSITS = '5000';

    public const SALARIES = '5100';

    public const INSURANCE_CLAIMS = '6150';

    public const FIXED_ASSETS = '1700';

    public const ACCUMULATED_DEPRECIATION = '1800';

    public const STAFF_ADVANCES = '1950';

    public const RECOVERIES = '4650';

    public const DISPOSAL_GAIN = '4700';

    public const LOAN_SALE_GAIN = '4710';

    public const LOAN_SALE_LOSS = '6810';

    public const EXCHANGE_GAIN = '4500';

    public const EXCHANGE_LOSS = '6820';

    public const PROVISION_EXPENSE = '5500';

    public const DEPRECIATION = '5600';

    public const BANK_CHARGES = '6300';

    public const DISPOSAL_LOSS = '6800';

    public const CASH_DIFFERENCES = '6850';

    public const INTEREST_DUE = '1540';

    public const INTEREST_IN_ADVANCE = '2450';

    public const SECURITY_DEPOSITS = '2380';

    public const LOAN_CORRECTIONS = '6860';

    public const OVERDRAFTS = '1530';

    public const UNCLAIMED = '2390';

    public const BETWEEN_BRANCHES = '1990';

    public const INTEREST_TAX = '2510';

    public const WITHHOLDING_TAX = '2520';

    public const WITHHELD_VAT = '2530';

    public const EXCISE_PAYABLE = '2540';

    public const VAT_PAYABLE = '2550';

    public const INCOME_TAX_PAYABLE = '2560';

    public const VAT_RECEIVABLE = '1970';

    public const PREPAID = '1900';

    public const INCOME_TAX = '6400';

    public const ACCRUED_INTEREST = '2400';

    public const RETAINED_EARNINGS = '3100';

    public const STATUTORY_RESERVE = '3200';

    public const DIVIDENDS_OWED = '2660';

    public const OVERDRAFT_INCOME = '4050';

    /** Payment method of a loan paid out of the deposit the borrower left with us. */
    public const FROM_DEPOSIT = 'Deposit';

    /** Payment method of a part of a loan the institution itself gives the borrower. */
    public const GOODWILL = 'Goodwill';

    /** Payment method of a loan settled by the institution's own insurance cover. */
    public const OWN_COVER = 'Insurance';

    /** A deposit that was already running when the books were opened here: no money moves. */
    public const BROUGHT_OVER = 'Opening';

    /** Payment method of a loan paid out of the client's own savings. */
    public const FROM_SAVINGS = 'Savings';

    /** Payment method of a loan cleared by a new loan of the same client. */
    public const TOP_UP = 'Top_Up';

    /** Payment method of an installment kept back from the salary of an employee who borrowed here. */
    public const FROM_SALARY = 'Salary';

    /** Journals that mirror a movement. They are corrected through that movement, never by hand. */
    public const AUTOMATIC_TYPES = [
        'loan_disbursement', 'loan_disbursement_reversal', 'loan_adjustment', 'loan_adjustment_reversal', 'loan_restated', 'loan_restated_reversal', 'account_revalued', 'loan_repayment', 'loan_repayment_reversal', 'loan_repayment_adjustment', 'loan_write_off', 'loan_write_off_reversal', 'loan_restructure',
        'provision', 'loan_recovery', 'loan_recovery_reversal', 'collateral_sale', 'collateral_sale_reversal', 'client_refund', 'client_refund_reversal', 'referral_reward', 'referral_reward_reversal', 'partner_payment', 'partner_payment_reversal',
        'loan_sold', 'loan_bought_back', 'partner_claim', 'partner_claim_used', 'partner_claim_used_reversal', 'partner_claim_returned',
        'year_close', 'year_close_reversal',
        'originator_commission', 'originator_commission_reversal', 'originator_payment', 'originator_payment_reversal',
        'savings_deposit', 'savings_withdrawal', 'savings_interest', 'savings_reversal', 'savings_transfer', 'savings_tax', 'savings_overdraft_interest', 'savings_unclaimed', 'savings_unclaimed_return', 'savings_overdrafts', 'interest_tax_payment',
        'savings_interest_correction', 'savings_tax_correction', 'savings_interest_reversal', 'savings_tax_reversal', 'savings_overdraft_interest_reversal', 'savings_accrual', 'charge_reversal',
        'fixed_deposit_open_reversal', 'recurring_deposit_payment_reversal', 'fixed_deposit_interest', 'fixed_deposit_open', 'fixed_deposit_close', 'fixed_deposit_renewal',
        'recurring_deposit_payment', 'recurring_deposit_close',
        'payroll_salary', 'payroll_salary_reversal', 'payroll_payment', 'payroll_payment_reversal', 'statutory_payment_reversal', 'loan_fund',
        'share_movement', 'share_movement_reversal', 'dividend', 'dividend_payment',
        'bank_line', 'gateway_fee', 'money_move', 'money_move_reversal', 'expense', 'expense_reversal', 'charge', 'insurer_payment',
        'interest_accrual', 'staff_advance', 'staff_advance_payment', 'asset_purchase', 'asset_purchase_reversal', 'asset_depreciation', 'asset_depreciation_reversal', 'asset_disposal', 'prepaid_release', 'prepaid_release_reversal', 'tax_payment', 'tax_payment_reversal', 'fee_tax', 'income_tax', 'till_difference', 'statutory_payment', 'client_move', 'branch_transfer_out', 'branch_transfer_in', 'branch_transfer_back',
        'supplier_bill', 'supplier_bill_reversal', 'supplier_payment', 'supplier_payment_reversal', 'opening_loan', 'opening_savings',
        'vicoba_meeting', 'vicoba_meeting_reversal', 'vicoba_social_payout', 'vicoba_adjustment', 'vicoba_shareout', 'vicoba_opening', 'vicoba_loan_payment', 'vicoba_fine_payment', 'vicoba_share_withdrawal', 'vicoba_shares_used', 'vicoba_loan_write_off', 'vicoba_transfer',
        'vicoba_apart', 'vicoba_undo', 'vicoba_transfer_reversal', 'vicoba_write_off_undo', 'vicoba_loan_recovery', 'vicoba_emergency_loan', 'vicoba_social_share',
        'ins_premium', 'ins_treaty', 'ins_receipt', 'ins_receipt_reversal', 'ins_claim', 'ins_settlement', 'ins_closing',
    ];

    public function __construct(private readonly MoneyAccounts $money) {}

    /**
     * Post a draft. Posting the same movement twice returns the first journal.
     *
     * @param  Draft  $draft
     * @param  bool  $again  For a journal that brings an account up to date, posted as often as it changes.
     */
    public function post(array $draft, bool $again = false): ?JournalEntry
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

        return DB::transaction(function () use ($draft, $lines, $again) {
            $existing = $again ? null : $this->existing($draft['type'], $draft['id']);
            if ($existing) {
                return $existing;
            }

            $entry = JournalEntry::create([
                'entry_date' => $draft['date'],
                'description' => $draft['description'],
                'reference_type' => $draft['type'],
                'reference_id' => $draft['id'],
                'status' => 'Posted',
                'created_by' => $draft['created_by'],
                'institution_id' => $draft['institution_id'],
                'branch_id' => $draft['branch_id'],
            ]);

            $change = [];
            foreach ($lines as &$line) {
                $line['coa_id'] = $this->accountId($draft['institution_id'], $line['account'], $line['override'] ?? null, $draft['branch_id']);
                $change[$line['coa_id']] = ($change[$line['coa_id']] ?? 0) + $line['debit'] - $line['credit'];
            }
            unset($line);
            $this->money->ensureCovers($draft['institution_id'], $draft['type'], $change, $draft['date']);

            foreach ($lines as $line) {
                JournalEntryLine::create([
                    'journal_id' => $entry->id,
                    'coa_id' => $line['coa_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                    'fx_amount' => $line['fx'] ?? null,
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
            $this->debit(self::LOANS_PORTFOLIO, $gross - $loan->partnerPrincipal($gross), 'Loan principal disbursed', $product?->coa_loan_receivable),
            $this->debit(self::PARTNERS_PAYABLE, $loan->partnerPrincipal($gross), 'Part lent by the partner'),
            $this->credit($this->cashAccount($method), $gross - $loan->deductions(), $loan->givesGoods() ? 'Paid to '.$loan->vendor?->name.' for goods' : 'Net amount paid to client', $this->ownCash($method, $product?->coa_cash_account)),
            $this->credit(self::ACCOUNTS_PAYABLE, (float) $loan->refinanced_amount, 'Kept to clear '.$loan->refinances?->loan_no),
            $this->credit(self::SECURITY_DEPOSITS, (float) $loan->security_deposit, 'Deposit kept for the borrower'),
            $this->credit(self::PROCESSING_FEE_INCOME, $processing - $loan->partnerFees($processing), 'Processing fee', $product?->coa_fee_income),
            $this->credit(self::PARTNERS_PAYABLE, $loan->partnerFees($processing), 'Part of the lending partner in the fee'),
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
        $partner = (float) $repayment->partner_principal + (float) $repayment->partner_interest + (float) $repayment->partner_fees;
        $partnerPenalty = min((float) $repayment->partner_fees, $loan->partnerFees((float) $repayment->penalty));
        $interest = (float) $repayment->interest - (float) $repayment->partner_interest;

        return $this->loanDraft($loan, 'loan_repayment', $repayment->id, $repayment->payment_date->toDateString(), 'Loan repayment '.$repayment->payment_no.' - '.$loan->loan_no, $repayment->created_by, [
            // Under the institution's own cover no money comes in: the claim is its expense.
            match ($repayment->payment_method) {
                self::OWN_COVER => $this->debit(self::INSURANCE_CLAIMS, (float) $repayment->amount, 'Claim under own cover'),
                self::FROM_SAVINGS => $this->debit(self::CLIENT_SAVINGS, (float) $repayment->amount, 'Paid from savings', $repayment->savingsTransaction?->account?->product?->coa_liability),
                self::FROM_DEPOSIT => $this->debit(self::SECURITY_DEPOSITS, (float) $repayment->amount, 'Paid from the deposit'),
                self::GOODWILL => $this->debit(self::LOAN_CORRECTIONS, (float) $repayment->amount, 'Given to the borrower'),
                self::TOP_UP => $this->debit(self::ACCOUNTS_PAYABLE, (float) $repayment->amount, 'Cleared by a new loan'),
                self::FROM_SALARY => $this->debit(self::ACCOUNTS_PAYABLE, (float) $repayment->amount, 'Kept back from the salary'),
                default => $this->debit($this->cashAccount($repayment->payment_method), (float) $repayment->amount, 'Repayment received', $this->ownCash($repayment->payment_method, $product?->coa_cash_account)),
            },
            $this->credit(self::LOANS_PORTFOLIO, (float) $repayment->principal - (float) $repayment->partner_principal, 'Principal repaid', $product?->coa_loan_receivable),
            // Closing a loan early can hand back interest that was paid in advance.
            $interest < 0
                ? $this->debit(self::INTEREST_INCOME, -$interest, 'Unearned interest returned', $product?->coa_interest_income)
                : $this->credit(self::INTEREST_INCOME, $interest, 'Interest received', $product?->coa_interest_income),
            $partner < 0 ? $this->debit(self::PARTNERS_PAYABLE, -$partner, 'Returned by the partner') : $this->credit(self::PARTNERS_PAYABLE, $partner, 'Part of the lending partner'),
            $this->credit(self::PENALTY_INCOME, (float) $repayment->penalty - $partnerPenalty, 'Penalty received', $product?->coa_penalty_income),
            $this->credit(self::PROCESSING_FEE_INCOME, (float) $repayment->fees - ((float) $repayment->partner_fees - $partnerPenalty), 'Fees received', $product?->coa_fee_income),
            $this->credit(self::ACCOUNTS_PAYABLE, $excess, 'Overpayment owed to client'),
        ]);
    }

    /**
     * What the books must still move after a payment was split again: the difference between what
     * was posted for it and what it should be now. The money itself did not change, so cash stays out of it.
     *
     * @return Draft|null Null when nothing was ever posted for the payment.
     */
    public function repaymentChanged(Loan $loan, LoanRepayment $repayment, float $excess, ?int $userId): ?array
    {
        $posted = $this->posted(['loan_repayment', 'loan_repayment_adjustment'], $repayment->id);
        if ($posted->isEmpty()) {
            return null;
        }
        $change = $posted->map(fn (float $amount) => -$amount)->all();
        // The money came into one account and stays there, whichever is the main one today.
        $cameInto = $posted->filter(fn (float $amount) => $amount > 0)->keys()->first(fn (int $account) => in_array($account, $this->money->coaIds($loan->institution_id), true));
        foreach ($this->nonZeroLines($this->repayment($loan, $repayment, $excess)) as $line) {
            $account = $cameInto && in_array($line['account'], MoneyAccounts::CODES, true) ? $cameInto : $this->accountId($loan->institution_id, $line['account'], $line['override'] ?? null, $loan->branch_id);
            $change[$account] = ($change[$account] ?? 0) + $line['debit'] - $line['credit'];
        }

        return $this->loanDraft($loan, 'loan_repayment_adjustment', $repayment->id, today()->toDateString(), 'Repayment '.$repayment->payment_no.' split again - '.$loan->loan_no, $userId, $this->linesOf($change, 'Split again'));
    }

    /**
     * Takes back everything that was posted for a payment.
     *
     * @return Draft|null
     */
    public function repaymentReversed(Loan $loan, LoanRepayment $repayment, string $reason, ?int $userId): ?array
    {
        $posted = $this->posted(['loan_repayment', 'loan_repayment_adjustment'], $repayment->id);
        // The same dollars go back, whatever they are worth today.
        $foreign = JournalEntryLine::whereNotNull('fx_amount')->whereHas('journal', fn ($query) => $query->withoutGlobalScopes()->whereIn('reference_type', ['loan_repayment', 'loan_repayment_adjustment'])->where('reference_id', $repayment->id))->get()->groupBy('coa_id')->map->sum('fx_amount')->map(fn ($amount) => (float) $amount);

        return $posted->isEmpty() ? null : $this->loanDraft($loan, 'loan_repayment_reversal', $repayment->id, today()->toDateString(), 'Reversal of '.$repayment->payment_no.' - '.$reason, $userId,
            array_map(fn (array $line): array => isset($foreign[$line['override']]) ? [...$line, 'fx' => -$foreign[$line['override']]] : $line, $this->linesOf($posted->map(fn (float $amount) => -$amount)->all(), 'Reversal: '.$repayment->payment_no)));
    }

    /**
     * Debit less credit on each account over all the journals of one movement.
     *
     * @param  list<string>  $types
     * @return Collection<int, float>
     */
    private function posted(array $types, int $id): Collection
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->whereIn('journal_entries.reference_type', $types)->where('journal_entries.reference_id', $id)->where('journal_entries.status', 'Posted')
            ->groupBy('journal_entry_lines.coa_id')->selectRaw('journal_entry_lines.coa_id, SUM(journal_entry_lines.debit - journal_entry_lines.credit) as amount')
            ->pluck('amount', 'coa_id')->map(fn ($amount) => round((float) $amount, 2));
    }

    /**
     * @param  array<int, float>  $amounts  Account id => debit less credit.
     * @return list<Line>
     */
    private function linesOf(array $amounts, string $memo): array
    {
        return collect($amounts)->map(fn (float $amount) => round($amount, 2))->filter()
            ->map(fn (float $amount, int $account) => $amount > 0 ? $this->debit('', $amount, $memo, $account) : $this->credit('', -$amount, $memo, $account))->values()->all();
    }

    /**
     * Money received on a loan that was written off. The loan left the books, so it is income.
     *
     * @return Draft
     */
    public function recovery(Loan $loan, LoanRecovery $recovery): array
    {
        return $this->loanDraft($loan, 'loan_recovery', $recovery->id, $recovery->paid_on->toDateString(), 'Recovered on written-off loan '.$loan->loan_no.' - '.$recovery->receipt_no, $recovery->created_by, [
            match ($recovery->payment_method) {
                self::FROM_SAVINGS => $this->debit(self::CLIENT_SAVINGS, (float) $recovery->amount, 'Paid from savings held', $recovery->savingsTransaction?->account?->product?->coa_liability),
                self::FROM_DEPOSIT => $this->debit(self::SECURITY_DEPOSITS, (float) $recovery->amount, 'Paid from the deposit'),
                default => $this->debit($this->cashAccount($recovery->payment_method), (float) $recovery->amount, 'Money recovered', $this->ownCash($recovery->payment_method, $loan->product?->coa_cash_account)),
            },
            $this->credit(self::RECOVERIES, (float) $recovery->amount - (float) $recovery->partner_amount, 'Recovered from a written-off loan'),
            $this->credit(self::PARTNERS_PAYABLE, (float) $recovery->partner_amount, 'Part of the lending partner'),
        ]);
    }

    /**
     * What a sale of collateral left after its costs and the loan. The part that paid the loan is booked with that payment.
     *
     * @return Draft
     */
    public function collateralSurplus(Loan $loan, CollateralSale $sale): array
    {
        return $this->loanDraft($loan, 'collateral_sale', $sale->id, $sale->sold_on->toDateString(), 'Left from the sale of collateral of '.$loan->loan_no, $sale->created_by, [
            $this->debit($this->cashAccount($sale->payment_method), (float) $sale->surplus, 'Money of the sale', $this->ownCash($sale->payment_method, $loan->product?->coa_cash_account)),
            $this->credit(self::ACCOUNTS_PAYABLE, (float) $sale->surplus, 'Belongs to the borrower'),
        ]);
    }

    /**
     * Principal that came onto a running loan: a further payout, a payment the bank took back, or a correction.
     * Waivers and moved installments change no account, for interest and charges are income only when paid.
     *
     * @return Draft
     */
    public function loanAdjustment(Loan $loan, LoanAdjustment $change): array
    {
        $amount = (float) $change->principal_change;
        $own = $this->ownCash($change->payment_method, $loan->product?->coa_cash_account);

        return $this->loanDraft($loan, 'loan_adjustment', $change->id, $change->happened_on->toDateString(), LoanAdjustment::NAMES[$change->kind].' - '.$loan->loan_no, $change->created_by, [
            $this->debit(self::LOANS_PORTFOLIO, $amount - $loan->partnerPrincipal($amount), 'Principal added', $loan->product?->coa_loan_receivable),
            $this->debit(self::PARTNERS_PAYABLE, $loan->partnerPrincipal($amount), 'Part of the lending partner'),
            $change->kind === LoanAdjustment::CORRECTION
                ? $this->credit(self::LOAN_CORRECTIONS, $amount, 'Correction of the principal')
                : $this->credit($this->cashAccount($change->payment_method), $amount, $change->kind === LoanAdjustment::PAYOUT ? 'Paid to the borrower' : 'Taken back by the bank', $own),
        ]);
    }

    /**
     * What a new exchange rate does to our part of the principal. Counted again, only the difference to what was posted moves.
     *
     * @return Draft
     */
    public function loanRestated(Loan $loan, LoanAdjustment $change, ?int $userId): array
    {
        $portfolio = $this->accountId($loan->institution_id, self::LOANS_PORTFOLIO, $loan->product?->coa_loan_receivable, $loan->branch_id);
        $posted = $this->posted(['loan_restated', 'loan_restated_reversal'], $change->id);
        $ours = (float) $change->principal_change - $loan->partnerPrincipal((float) $change->principal_change);

        return $this->loanDraft($loan, 'loan_restated', $change->id, $posted->isEmpty() ? $change->happened_on->toDateString() : today()->toDateString(), 'New exchange rate - '.$loan->loan_no, $userId, $this->exchange($portfolio, $ours - ($posted[$portfolio] ?? 0.0)));
    }

    /** @return Draft */
    public function accountRevalued(BankAccount $account, float $change, float $rate, string $date, ?int $userId): array
    {
        $lines = $this->exchange($account->coa_id, $change);
        $lines[0]['fx'] = 0.0;

        return $this->draft('account_revalued', $account->id, $account->institution_id, $account->branch_id, $date, $account->name.' at TZS '.number_format($rate, 2).' for 1 '.$account->currency, $userId, $lines);
    }

    /** @return list<Line> */
    private function exchange(int $account, float $change): array
    {
        return $change >= 0
            ? [$this->debit('', $change, 'Worth more in shillings', $account), $this->credit(self::EXCHANGE_GAIN, $change, 'Exchange rate went up')]
            : [$this->credit('', -$change, 'Worth less in shillings', $account), $this->debit(self::EXCHANGE_LOSS, -$change, 'Exchange rate went down')];
    }

    /**
     * The principal leaves the books and the investor owes the price; the difference is a gain or a loss.
     *
     * @return Draft
     */
    public function loanSold(Loan $loan, LoanTransfer $transfer): array
    {
        $gain = round($transfer->price - $transfer->principal, 2);

        return $this->loanDraft($loan, 'loan_sold', $transfer->id, $transfer->sells_on->toDateString(), 'Sold '.$loan->loan_no.' to '.$transfer->partner->name, $transfer->created_by, [
            $this->debit(self::PARTNERS_PAYABLE, $transfer->price, 'Price owed by the investor'),
            $this->credit(self::LOANS_PORTFOLIO, $transfer->principal, 'Principal sold', $loan->product?->coa_loan_receivable),
            $gain < 0 ? $this->debit(self::LOAN_SALE_LOSS, -$gain, 'Sold below what was owed') : $this->credit(self::LOAN_SALE_GAIN, $gain, 'Sold above what was owed'),
        ]);
    }

    /** @return Draft */
    public function loanBoughtBack(Loan $loan, LoanTransfer $transfer): array
    {
        $gain = round($transfer->return_principal - $transfer->return_price, 2);

        return $this->loanDraft($loan, 'loan_bought_back', $transfer->id, $transfer->returns_on->toDateString(), 'Bought back '.$loan->loan_no.' from '.$transfer->partner->name, $transfer->returned_by, [
            $this->debit(self::LOANS_PORTFOLIO, $transfer->return_principal, 'Principal is ours again', $loan->product?->coa_loan_receivable),
            $this->credit(self::PARTNERS_PAYABLE, $transfer->return_price, 'Price owed to the investor'),
            $gain < 0 ? $this->debit(self::LOAN_SALE_LOSS, -$gain, 'Bought above what is owed') : $this->credit(self::LOAN_SALE_GAIN, $gain, 'Bought below what is owed'),
        ]);
    }

    /** Whether the last journal of a movement was taken back, so that the movement may be booked once more. */
    public function isUndone(string $type, int $id): bool
    {
        $count = fn (string $which): int => JournalEntry::withoutGlobalScopes()->where('reference_type', $which)->where('reference_id', $id)->count();

        return ($done = $count($type)) > 0 && $done === $count($type.'_reversal');
    }

    /** Takes back the last journal of a movement that can be done, undone and done again. */
    public function undo(string $type, int $id, string $reason, ?int $userId): void
    {
        $last = JournalEntry::withoutGlobalScopes()->where('reference_type', $type)->where('reference_id', $id)->latest('id')->first();
        if ($last && ! $this->isUndone($type, $id)) {
            $this->post($this->reversal($last, $type.'_reversal', $id, $reason, $userId), again: true);
        }
    }

    /** @return Draft */
    public function clientRefund(Loan $loan, ClientRefund $refund): array
    {
        return $this->loanDraft($loan, 'client_refund', $refund->id, $refund->paid_on->toDateString(), 'Given back to the borrower of '.$loan->loan_no, $refund->created_by, [
            ...match (true) {
                (bool) $refund->from_deposit => [$this->debit(self::SECURITY_DEPOSITS, (float) $refund->amount, 'Deposit of the borrower')],
                (bool) $refund->from_insurance => [
                    $this->debit(self::PREMIUMS_PAYABLE, (float) $refund->premium_part, 'Premium the insurer no longer earns'),
                    $this->debit(self::INSURANCE_FEE_INCOME, (float) $refund->amount - (float) $refund->premium_part, 'Unused insurance fee'),
                ],
                default => [$this->debit(self::ACCOUNTS_PAYABLE, (float) $refund->amount, 'Paid above what was owed')],
            },
            $refund->payment_method === self::FROM_SAVINGS
                ? $this->credit(self::CLIENT_SAVINGS, (float) $refund->amount, 'Put into savings', $refund->savingsTransaction?->account?->product?->coa_liability)
                : $this->credit($this->cashAccount($refund->payment_method), (float) $refund->amount, 'Given back', $this->ownCash($refund->payment_method, $loan->product?->coa_cash_account)),
        ]);
    }

    /** @return Draft */
    public function referralReward(ReferralReward $reward): array
    {
        return $this->draft('referral_reward', $reward->id, $reward->institution_id, $reward->client->branch_id, $reward->paid_on->toDateString(), 'Reward of '.$reward->client->full_name.' for bringing '.$reward->brought->full_name, $reward->created_by, [
            $this->debit(self::MARKETING, (float) $reward->amount, 'Reward for bringing a client'), $this->credit($this->cashAccount($reward->payment_method), (float) $reward->amount, 'Reward paid'),
        ]);
    }

    /** @return Draft */
    public function partnerPayment(PartnerPayment $payment): array
    {
        $amount = (float) $payment->amount;
        $cash = $this->cashAccount($payment->payment_method);

        return $this->draft('partner_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), ($payment->direction === 'in' ? 'Received from ' : 'Paid to ').$payment->partner->name, $payment->created_by, $payment->direction === 'in'
            ? [$this->debit($cash, $amount, 'Money received'), $this->credit(self::PARTNERS_PAYABLE, $amount, 'Money of the lending partner')]
            : [$this->debit(self::PARTNERS_PAYABLE, $amount, 'Paid to the lending partner'), $this->credit($cash, $amount, 'Money paid out')]);
    }

    /** @return Draft */
    public function partnerClaim(PartnerClaim $claim): array
    {
        return $this->loanDraft($claim->loan, 'partner_claim', $claim->id, $claim->claimed_on->toDateString(), 'Loss cover of '.$claim->partner->name.' for '.$claim->loan->loan_no, $claim->created_by, [
            $this->debit(self::PARTNERS_PAYABLE, $claim->amount, 'Owed by the partner'), $this->credit(self::LOSS_COVER_HELD, $claim->amount, 'Held until the loan ends'),
        ]);
    }

    /**
     * What is held pays for the loss, on the account the write-off was charged to, or goes back to the partner.
     *
     * @return Draft
     */
    public function partnerClaimEnd(PartnerClaim $claim, string $type): array
    {
        $isUsed = $type === 'partner_claim_used';

        return $this->loanDraft($claim->loan()->withoutGlobalScopes()->first(), $type, $claim->id, $claim->ended_on->toDateString(), $isUsed ? 'Loss cover used for a write-off' : 'Loss cover given back', null, [
            $this->debit(self::LOSS_COVER_HELD, $claim->amount, 'No longer held'), $this->credit($isUsed ? self::LOAN_LOSS_PROVISION : self::PARTNERS_PAYABLE, $claim->amount, $isUsed ? 'Part of the loss carried by the partner' : 'Given back to the partner'),
        ]);
    }

    /**
     * Brings every income and expense account back to zero. The balances are credit less debit, by account.
     *
     * @param  Collection<int, float>  $balances
     * @return Draft
     */
    public function yearClose(YearClosing $closing, Collection $balances, string $date): array
    {
        $codes = Coa::withoutGlobalScopes()->whereKey($balances->keys())->pluck('code', 'id');
        $kept = round($closing->profit - $closing->to_reserve, 2);

        return $this->draft('year_close', $closing->id, $closing->institution_id, null, $date, 'Result of '.$closing->year, $closing->created_by, [
            ...$balances->map(fn (float $net, int $id): array => $net > 0 ? $this->debit($codes[$id], $net, 'Closed for the year', $id) : $this->credit($codes[$id], -$net, 'Closed for the year', $id))->values()->all(),
            $kept >= 0 ? $this->credit(self::RETAINED_EARNINGS, $kept, 'Profit kept') : $this->debit(self::RETAINED_EARNINGS, -$kept, 'Loss of the year'),
            $this->credit(self::STATUTORY_RESERVE, $closing->to_reserve, 'Put into the reserve'),
        ]);
    }

    /** @return Draft */
    public function originatorCommission(Loan $loan): array
    {
        return $this->loanDraft($loan, 'originator_commission', $loan->id, $loan->disbursement_date->toDateString(), 'Commission of '.$loan->originator->name.' for '.$loan->loan_no, $loan->disbursed_by, [
            $this->debit(self::LOAN_COMMISSIONS, (float) $loan->originator_commission, 'Commission for the loan'), $this->credit(self::COMMISSIONS_OWED, (float) $loan->originator_commission, 'Owed to '.$loan->originator->name),
        ]);
    }

    /** @return Draft */
    public function originatorPayment(OriginatorPayment $payment): array
    {
        $amount = (float) $payment->amount;

        return $this->draft('originator_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), 'Commission paid to '.$payment->originator->name, $payment->created_by, [
            $this->debit(self::COMMISSIONS_OWED, $amount, 'Commission paid'), $this->credit($this->cashAccount($payment->payment_method), $amount, 'Money paid out'),
        ]);
    }

    /**
     * The change in interest earned but not received, and in interest received before it was earned.
     *
     * @return Draft
     */
    public function interestEarned(int $institutionId, ?int $branchId, int $incomeAccount, float $due, float $advance, string $date, ?int $createdBy): array
    {
        $move = fn (string $account, float $amount, string $memo, ?int $own = null): array => $amount >= 0 ? $this->debit($account, $amount, $memo, $own) : $this->credit($account, -$amount, $memo, $own);

        return $this->draft('interest_accrual', $incomeAccount, $institutionId, $branchId, $date, 'Interest earned on loans up to '.$date, $createdBy, [
            $move(self::INTEREST_DUE, $due, 'Earned, not received yet'),
            $move(self::INTEREST_IN_ADVANCE, -$advance, 'Received before it was earned'),
            $move(self::INTEREST_INCOME, $advance - $due, 'Interest earned', $incomeAccount),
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
                'debit' => (float) $line->credit, 'credit' => (float) $line->debit, 'memo' => 'Reversal: '.$line->memo, 'fx' => $line->fx_amount === null ? null : -(float) $line->fx_amount,
            ])->all(),
        ];
    }

    /** @return Draft Brings the allowance of a branch to what it should be. Only the difference is a cost, or a release. */
    public function provision(int $institutionId, ?int $branchId, float $change, string $date, string $description, ?int $userId): array
    {
        return $this->draft('provision', 0, $institutionId, $branchId, $date, $description, $userId, $change >= 0
            ? [$this->debit(self::PROVISION_EXPENSE, $change, 'Provision expense'), $this->credit(self::LOAN_LOSS_PROVISION, $change, 'Provision allowance')]
            : [$this->debit(self::LOAN_LOSS_PROVISION, -$change, 'Provision allowance'), $this->credit(self::PROVISION_EXPENSE, -$change, 'Provision released')]);
    }

    /**
     * Principal that is lost uses up the allowance first. What the allowance does not hold is a cost at once.
     *
     * @return list<Line>
     */
    private function lost(int $institutionId, float $amount, string $memo): array
    {
        $held = max(0.0, -$this->money->balance($this->accountId($institutionId, self::LOAN_LOSS_PROVISION, null)));
        $covered = round(min($held, $amount), 2);

        return [$this->debit(self::LOAN_LOSS_PROVISION, $covered, $memo), $this->debit(self::PROVISION_EXPENSE, $amount - $covered, 'Loss above the allowance')];
    }

    /** @return Draft */
    public function writeOff(Loan $loan, float $principal, ?int $createdBy): array
    {
        // The partner carries the loss on its own part, which was never ours.
        $principal = round($principal - $loan->partnerPrincipal($principal), 2);

        return $this->loanDraft($loan, 'loan_write_off', $loan->id, ($loan->written_off_at ?? now())->toDateString(), 'Write-off '.$loan->loan_no.' - '.$loan->write_off_reason, $createdBy, [
            ...$this->lost((int) $loan->institution_id, $principal, 'Write-off charged to loan loss provision'),
            $this->credit(self::LOANS_PORTFOLIO, $principal, 'Loans portfolio reduced by write-off', $loan->product?->coa_loan_receivable),
        ]);
    }

    /** @return Draft */
    public function forgiveness(Loan $loan, LoanRestructure $restructure): array
    {
        $amount = round((float) $restructure->arrears_forgiven - $loan->partnerPrincipal((float) $restructure->arrears_forgiven), 2);

        return $this->loanDraft($loan, 'loan_restructure', $restructure->id, $restructure->approved_at->toDateString(), 'Principal forgiven on restructure '.$loan->loan_no, $restructure->created_by, [
            ...$this->lost((int) $loan->institution_id, $amount, 'Principal forgiven'),
            $this->credit(self::LOANS_PORTFOLIO, $amount, 'Loans portfolio reduced by forgiveness', $loan->product?->coa_loan_receivable),
        ]);
    }

    /**
     * Savings of one product becoming savings of another. Nothing to book when both are kept on the same account.
     *
     * @return Draft
     */
    public function savingsTransfer(SavingsTransaction $out, SavingsTransaction $in): array
    {
        [$from, $to] = [$out->account->product?->coa_liability, $in->account->product?->coa_liability];
        $amount = $from == $to ? 0.0 : (float) $out->amount;

        return $this->draft('savings_transfer', $out->id, $out->account->institution_id, $out->account->branch_id, today()->toDateString(), 'Savings moved from '.$out->account->account_no.' to '.$in->account->account_no, $out->created_by, [
            $this->debit(self::CLIENT_SAVINGS, $amount, 'Left '.$out->account->account_no, $from),
            $this->credit(self::CLIENT_SAVINGS, $amount, 'Came to '.$in->account->account_no, $to),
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
            'Tax' => ['savings_tax', $this->fromSavings($amount, $product, self::INTEREST_TAX, 'Tax kept back from interest')],
            'Interest_Correction' => ['savings_interest_correction', [
                $this->debit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability),
                $this->credit(self::INTEREST_ON_DEPOSITS, $amount, 'Interest taken back', $product?->coa_interest_expense),
            ]],
            'Tax_Correction' => ['savings_tax_correction', [
                $this->debit(self::INTEREST_TAX, $amount, 'Tax on interest taken back'),
                $this->credit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability),
            ]],
            'Overdraft_Interest' => ['savings_overdraft_interest', $this->fromSavings($amount, $product, self::OVERDRAFT_INCOME, 'Interest on the overdraft')],
            'Unclaimed' => ['savings_unclaimed', $this->fromSavings($amount, $product, self::UNCLAIMED, 'Nobody claimed these savings')],
            'Unclaimed_Return' => ['savings_unclaimed_return', [
                $this->debit(self::UNCLAIMED, $amount, 'The owner came back'),
                $this->credit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability),
            ]],
        };

        return [
            'type' => $type,
            'id' => $transaction->id,
            'institution_id' => $account->institution_id,
            'branch_id' => $account->branch_id,
            'date' => $date ?? $transaction->created_at->toDateString(),
            'description' => 'Savings '.strtolower($transaction->name()).' '.$transaction->reference.' - '.$account->account_no,
            'created_by' => $transaction->created_by,
            'loan_id' => null,
            'client_id' => $account->client_id,
            'lines' => $lines,
        ];
    }

    /** @return list<Line> */
    private function fromSavings(float $amount, ?SavingsProduct $product, string $to, string $memo): array
    {
        return [$this->debit(self::CLIENT_SAVINGS, $amount, 'Client savings', $product?->coa_liability), $this->credit($to, $amount, $memo)];
    }

    /** @return Draft Moves what accounts are below zero between savings and overdrafts. */
    public function overdrafts(int $institutionId, ?int $branchId, int $savingsAccountId, float $change, string $date): array
    {
        return $this->draft('savings_overdrafts', $savingsAccountId, $institutionId, $branchId, $date, 'Accounts below zero', null, $change >= 0
            ? [$this->debit(self::OVERDRAFTS, $change, 'Lent as overdrafts'), $this->credit(self::CLIENT_SAVINGS, $change, 'Accounts below zero', $savingsAccountId)]
            : [$this->debit(self::CLIENT_SAVINGS, -$change, 'Accounts below zero', $savingsAccountId), $this->credit(self::OVERDRAFTS, -$change, 'Overdrafts repaid')]);
    }

    /** @return Draft The change in interest that savers have earned and not been given yet. */
    public function interestOwed(int $institutionId, ?int $branchId, int $expenseAccount, float $change, string $date, ?int $createdBy): array
    {
        return $this->draft('savings_accrual', $expenseAccount, $institutionId, $branchId, $date, 'Interest owed to savers up to '.$date, $createdBy, $change >= 0
            ? [$this->debit(self::INTEREST_ON_DEPOSITS, $change, 'Interest savers earned', $expenseAccount), $this->credit(self::ACCRUED_INTEREST, $change, 'Earned, not given yet')]
            : [$this->debit(self::ACCRUED_INTEREST, -$change, 'Given to savers'), $this->credit(self::INTEREST_ON_DEPOSITS, -$change, 'Interest counted before', $expenseAccount)]);
    }

    /** @return Draft */
    public function interestTaxPaid(InterestTaxPayment $payment): array
    {
        return $this->draft('interest_tax_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), 'Tax on interest of '.$payment->month, $payment->created_by, [
            $this->debit(self::INTEREST_TAX, (float) $payment->amount, 'Withholding tax handed over'),
            $this->credit($this->cashAccount($payment->payment_method), (float) $payment->amount, 'Paid to the revenue authority'),
        ]);
    }

    /**
     * The side of a deposit where money comes in or goes out: cash, a bank, a phone, or the client's own savings.
     *
     * @return Line
     */
    private function moneySide(FixedDeposit|RecurringDeposit $deposit, ?string $method, float $amount, bool $in): array
    {
        [$code, $own] = match ($method) {
            self::FROM_SAVINGS => [self::CLIENT_SAVINGS, SavingsAccount::withoutGlobalScopes()->find($deposit->savings_account_id)?->product?->coa_liability],
            self::BROUGHT_OVER => [self::OPENING_BALANCES, null],
            default => [$this->cashAccount($method), null],
        };

        return $in ? $this->debit($code, $amount, 'Money received', $own) : $this->credit($code, $amount, 'Money paid out', $own);
    }

    /** @return Line The same for shares and dividends. */
    private function memberSide(ShareAccount $account, string $method, float $amount, bool $in): array
    {
        [$code, $own] = $method === self::FROM_SAVINGS ? [self::CLIENT_SAVINGS, $account->savingsAccount?->product?->coa_liability] : [$this->cashAccount($method), null];

        return $in ? $this->debit($code, $amount, 'Money received', $own) : $this->credit($code, $amount, 'Money paid out', $own);
    }

    /** @return Draft Shares given back above or below what was paid for them change the earnings kept by the institution. */
    public function shareMovement(ShareMovement $movement): array
    {
        $account = $movement->account;
        [$amount, $capital, $fee] = [(float) $movement->amount, (float) $movement->capital, (float) $movement->fee];
        $memo = $movement->shares.' shares, '.$account->account_no;
        $gap = round($capital - $amount, 2);

        return ['client_id' => $account->client_id] + $this->draft('share_movement', $movement->id, $account->institution_id, $account->branch_id, $movement->moved_on->toDateString(), 'Shares '.strtolower($movement->type).' '.$account->account_no, $movement->created_by, $movement->type === ShareMovement::BUY ? [
            $this->memberSide($account, $movement->payment_method, $amount + $fee, true), $this->credit(self::SHARE_CAPITAL, $capital, $memo), $this->credit(self::PROCESSING_FEE_INCOME, $fee, 'Fee on shares'),
        ] : [
            $this->debit(self::SHARE_CAPITAL, $capital, $memo),
            $gap >= 0 ? $this->credit(self::RETAINED_EARNINGS, $gap, 'Given back below what was paid') : $this->debit(self::RETAINED_EARNINGS, -$gap, 'Given back above what was paid'),
            $this->credit(self::PROCESSING_FEE_INCOME, $fee, 'Fee on shares'), $this->memberSide($account, $movement->payment_method, $amount - $fee, false),
        ]);
    }

    /** @return Draft */
    public function dividend(Dividend $dividend): array
    {
        return $this->draft('dividend', $dividend->id, $dividend->institution_id, null, $dividend->approved_on->toDateString(), 'Dividend on '.$dividend->product->name.' to '.$dividend->ends_on->format('d M Y'), $dividend->approved_by, [
            $this->debit(self::RETAINED_EARNINGS, (float) $dividend->amount, 'Profit shared out'), $this->credit(self::DIVIDENDS_OWED, (float) $dividend->amount, 'Owed to members'),
        ]);
    }

    /** @return Draft */
    public function dividendPayment(DividendLine $line): array
    {
        $account = $line->account;

        return ['client_id' => $account->client_id] + $this->draft('dividend_payment', $line->id, $account->institution_id, $account->branch_id, $line->paid_on->toDateString(), 'Dividend of '.$account->account_no, $line->paid_by, [
            $this->debit(self::DIVIDENDS_OWED, (float) $line->amount, 'Dividend'), $this->credit(self::INTEREST_TAX, (float) $line->tax, 'Tax kept back from the dividend'), $this->memberSide($account, $line->payment_method, $line->net(), false),
        ]);
    }

    /** @return list<Line> Interest given, or taken back when an early end allows less than was paid on the way. */
    private function depositInterest(float $interest, float $tax): array
    {
        return [
            $interest >= 0 ? $this->debit(self::INTEREST_ON_DEPOSITS, $interest, 'Interest on deposit') : $this->credit(self::INTEREST_ON_DEPOSITS, -$interest, 'Interest taken back'),
            $this->credit(self::INTEREST_TAX, $tax, 'Tax kept back from interest'),
        ];
    }

    /** @return Draft Interest of a deposit paid into savings on the way. */
    public function fixedDepositInterest(FixedDeposit $deposit, int $transactionId, float $interest, float $tax, string $date): array
    {
        return $this->depositDraft($deposit, 'fixed_deposit_interest', $transactionId, $date, 'Interest of fixed deposit '.$deposit->deposit_no, $deposit->created_by, [
            ...$this->depositInterest($interest, $tax), $this->moneySide($deposit, self::FROM_SAVINGS, $interest - $tax, false),
        ]);
    }

    /** @return Draft */
    public function fixedDepositOpened(FixedDeposit $deposit): array
    {
        $amount = (float) $deposit->principal_amount;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_open', $deposit->start_date->toDateString(), 'Fixed deposit opened ', [
            $this->moneySide($deposit, $deposit->payment_method, $amount, true),
            $this->credit(self::FIXED_DEPOSITS, $amount, 'Fixed deposit principal'),
        ]);
    }

    /** @return Draft */
    public function fixedDepositClosed(FixedDeposit $deposit, ?float $interest = null, float $tax = 0): array
    {
        $amount = (float) $deposit->principal_amount;
        $interest ??= (float) $deposit->interest_paid;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_close', ($deposit->closed_date ?? now())->toDateString(), 'Fixed deposit closed ', [
            $this->debit(self::FIXED_DEPOSITS, $amount, 'Fixed deposit principal returned'),
            ...$this->depositInterest($interest, $tax),
            $this->moneySide($deposit, $deposit->paid_into, $amount + $interest - $tax, false),
        ]);
    }

    /**
     * Interest added to the principal, or paid into savings, when a matured deposit rolls over.
     *
     * @return Draft
     */
    public function fixedDepositRenewed(FixedDeposit $deposit, ?float $interest = null, float $tax = 0, bool $toSavings = false): array
    {
        $interest ??= (float) $deposit->interest_paid;

        return $this->fixedDepositDraft($deposit, 'fixed_deposit_renewal', $deposit->closed_date->toDateString(), 'Fixed deposit renewed ', [
            ...$this->depositInterest($interest, $tax),
            $toSavings ? $this->moneySide($deposit, self::FROM_SAVINGS, $interest - $tax, false) : $this->credit(self::FIXED_DEPOSITS, $interest - $tax, 'Interest added to principal'),
        ]);
    }

    /** @return Draft */
    public function recurringDepositPayment(RecurringDeposit $deposit, RecurringDepositInstallment $installment, ?int $createdBy): array
    {
        $amount = (float) $installment->amount;

        return $this->depositDraft($deposit, 'recurring_deposit_payment', $installment->id, $installment->paid_date->toDateString(), 'Recurring deposit '.$deposit->deposit_no.' installment '.$installment->installment_no, $createdBy, [
            $this->moneySide($deposit, $installment->payment_method, $amount + (float) $installment->late_fee, true),
            $this->credit(self::RECURRING_DEPOSITS, $amount, 'Recurring deposit contribution'),
            $this->credit(self::PENALTY_INCOME, (float) $installment->late_fee, 'Fee for a late contribution'),
        ]);
    }

    /** @return Draft */
    public function recurringDepositClosed(RecurringDeposit $deposit, float $principal, ?int $createdBy): array
    {
        $interest = (float) $deposit->interest_paid;

        return $this->depositDraft($deposit, 'recurring_deposit_close', $deposit->id, $deposit->closed_date->toDateString(), 'Recurring deposit closed '.$deposit->deposit_no, $createdBy, [
            $this->debit(self::RECURRING_DEPOSITS, $principal, 'Contributions returned'),
            ...$this->depositInterest($interest, (float) $deposit->tax_withheld),
            $this->moneySide($deposit, $deposit->paid_into, $principal + $interest - (float) $deposit->tax_withheld, false),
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
            match (true) {
                $item->advance_id !== null => self::STAFF_ADVANCES,
                // Taken back by the employer itself, so the salary cost less.
                $item->payhead_id === null && $item->staff_loan_id === null => self::SALARIES,
                default => $this->withheldFor($item->payhead?->category),
            },
            (float) $item->amount, $item->payhead_name, $item->payhead?->coa_id,
        ));

        // The cost belongs to the month that was worked, also when it is approved in the next one.
        $earned = AccountingPeriod::openDay($salary->employee->institution_id, today()->min(Carbon::createFromFormat('!Y-m', $salary->payroll_month)->endOfMonth()->startOfDay()));

        return $this->salaryDraft($salary, 'payroll_salary', $earned, 'Salary for ', $createdBy, [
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

    /**
     * What a client owes and is owed leaves the books of one branch, and enters those of another.
     *
     * @param  array<int, float>  $balances  Account id => debit less credit in the old branch.
     * @return Draft
     */
    public function clientMoved(ClientMove $move, ?int $branchId, ?int $loanId, array $balances, bool $arrives): array
    {
        $sign = $arrives ? 1 : -1;
        $total = $sign * array_sum($balances);
        $memo = $arrives ? 'Came from another branch' : 'Went to another branch';

        return [...$this->draft('client_move', $move->id, $move->institution_id, $branchId, today()->toDateString(), $move->client->full_name.' moved to '.$move->toBranch->name, $move->decided_by, [
            ...$this->linesOf(array_map(fn (float $amount) => $sign * $amount, $balances), $memo),
            $total > 0 ? $this->credit(self::BETWEEN_BRANCHES, $total, $memo) : $this->debit(self::BETWEEN_BRANCHES, -$total, $memo),
        ]), 'client_id' => $move->client_id, 'loan_id' => $loanId];
    }

    /**
     * Cash between branches: `out` when it is sent, `in` when the other branch has counted it, `back` when it never went.
     *
     * @return Draft
     */
    public function branchTransfer(BranchTransfer $transfer, string $way, ?int $userId): array
    {
        $amount = (float) $transfer->amount;
        [$branch, $date, $place] = match ($way) {
            'in' => [$transfer->to_branch_id, $transfer->received_on, $transfer->received_into],
            'back' => [$transfer->from_branch_id, today(), $transfer->sent_from],
            default => [$transfer->from_branch_id, $transfer->sent_on, $transfer->sent_from],
        };
        $memo = $transfer->fromBranch->name.' to '.$transfer->toBranch->name;

        return $this->draft('branch_transfer_'.$way, $transfer->id, $transfer->institution_id, $branch, $date->toDateString(), 'Cash between branches '.$transfer->transfer_no, $userId, $way === 'out'
            ? [$this->debit(self::BETWEEN_BRANCHES, $amount, $memo), $this->credit($this->cashAccount($place), $amount, $memo)]
            : [$this->debit($this->cashAccount($place), $amount, $memo), $this->credit(self::BETWEEN_BRANCHES, $amount, $memo)]);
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

    /** @return Draft What only the bank knew, written from its statement. */
    public function bankLine(BankStatementLine $line, int $otherAccount, string $note, int $userId): array
    {
        // The statement is in the currency of the account.
        $currency = app(Currencies::class)->ofAccount($line->coa_id);
        $worth = $currency ? round($line->amount * Currencies::rate($line->institution_id, $currency, $line->happened_on), 2) : $line->amount;
        $side = fn (int $account, float $amount): array => $amount > 0 ? $this->debit('', $amount, $note, $account) : $this->credit('', -$amount, $note, $account);

        return $this->draft('bank_line', $line->id, $line->institution_id, null, $line->happened_on->toDateString(), 'From the bank statement: '.$note.($line->reference ? ' '.$line->reference : ''), $userId, [[...$side($line->coa_id, $worth), 'fx' => $currency ? $line->amount : null], $side($otherAccount, -$worth)]);
    }

    /** @return Draft Money put in, taken out, or moved from one own account to another with what the bank took for it. */
    public function moneyMove(MoneyMove $move): array
    {
        $other = MoneyMove::SOURCES[$move->source][1] ?? '';
        $draft = $this->draft('money_move', $move->id, $move->institution_id, $move->branch_id, $move->moved_on->toDateString(), $move->move_no.' '.$move->describe().($move->reference ? ' '.$move->reference : ''), $move->created_by, match ($move->kind) {
            MoneyMove::IN => [$this->debit('', $move->amount, 'Money put in', $move->to_coa_id), $this->credit($other, $move->amount, MoneyMove::SOURCES[$move->source][0])],
            MoneyMove::OUT => [$this->debit($other, $move->amount, MoneyMove::SOURCES[$move->source][0]), $this->credit('', $move->amount, 'Money taken out', $move->from_coa_id)],
            default => [$this->debit('', $move->amount, 'Moved in', $move->to_coa_id), $this->debit(self::BANK_CHARGES, $move->fee, 'Cost of moving the money'), $this->credit('', $move->amount + $move->fee, 'Moved out', $move->from_coa_id)],
        });
        foreach ($move->fx_amount ? $draft['lines'] : [] as $index => $line) {
            if ($line['override'] && app(Currencies::class)->ofAccount($line['override'])) {
                // What the bank took comes on top of what was moved.
                $draft['lines'][$index]['fx'] = $line['debit'] > 0 ? $move->fx_amount : -round($move->fx_amount * ($move->amount + $move->fee) / $move->amount, 2);
            }
        }

        return $draft;
    }

    /**
     * The groups' money is held for their members, so it is a debt of the
     * institution and never its own capital, loans or income. It lies in accounts of its own.
     *
     * @param  array{shares: float, social: float, fine: float, repay: float, disb: float}  $totals
     * @param  array{principal: float, interest: float, social_interest: float}  $repaid
     * @return Draft
     */
    public function vicobaMeeting(VicobaMeeting $meeting, Group $group, array $totals, array $repaid, ?int $createdBy): array
    {
        $cash = $totals['shares'] + $totals['social'] + $totals['fine'] + $totals['repay'] - $totals['disb'];
        $box = self::VICOBA_PLACES['box'];

        return $this->vicobaDraft($group, 'vicoba_meeting', $meeting->id, $meeting->meeting_date->toDateString(), "VICOBA meeting {$meeting->meeting_no}", $createdBy, [
            $cash >= 0 ? $this->debit($box, $cash, 'Net cash collected') : $this->credit($box, -$cash, 'Net cash paid out'),
            $this->debit(self::VICOBA_LOANS, $totals['disb'], 'Group loans given'),
            $this->credit(self::VICOBA_LOANS, $repaid['principal'], 'Group loans repaid'),
            $this->credit(self::VICOBA_SURPLUS, $repaid['interest'] - $repaid['social_interest'], 'Interest for the group'),
            $this->credit(self::VICOBA_SHARES, $totals['shares'], 'Shares bought'),
            $this->credit(self::VICOBA_SOCIAL_FUND, $totals['social'] + $repaid['social_interest'] + ($meeting->fines_to === 'loan_fund' ? 0 : $totals['fine']), 'Social fund and fines'),
            $this->credit(self::VICOBA_SURPLUS, $meeting->fines_to === 'loan_fund' ? $totals['fine'] : 0, 'Fines for the group'),
        ]);
    }

    /**
     * Any other movement of a group's money.
     *
     * @param  array<string, float>  $accounts  Account code => amount; above zero is a debit, below zero a credit.
     * @return Draft
     */
    public function vicobaMoney(string $type, int $id, Group $group, string $date, string $description, array $accounts, ?int $createdBy): array
    {
        return $this->vicobaDraft($group, $type, $id, $date, $description, $createdBy, collect($accounts)
            ->map(fn (float $amount, string $account) => $amount >= 0 ? $this->debit($account, $amount, $description) : $this->credit($account, -$amount, $description))->values()->all());
    }

    /** The account of the money other than a member's own: a lender's, the social fund's or what the group earned. */
    public static function vicobaFund(string $fund, ?string $category = null): string
    {
        return match (true) {
            in_array($category, VicobaMoney::BORROWING, true) => self::VICOBA_BORROWED,
            $fund === 'social_fund' => self::VICOBA_SOCIAL_FUND,
            default => self::VICOBA_SURPLUS,
        };
    }

    /**
     * A movement of a group taken back. What was written before the groups' money had its own accounts is taken back there.
     *
     * @return Draft
     */
    public function vicobaUndo(JournalEntry $original, string $type, int $id, string $reason, ?int $createdBy): array
    {
        $draft = $this->reversal($original, $type, $id, $reason, $createdBy);
        $codes = Coa::withoutGlobalScopes()->whereIn('id', array_column($draft['lines'], 'override'))->pluck('code', 'id');
        $old = [self::CASH => 'box', self::BANK => 'bank', self::MOBILE_MONEY => 'mobile'];
        // Money of a group that the institution itself keeps, from a payment by phone, did lie in the account of the institution.
        $isOurs = str_contains((string) $original->description, self::VICOBA_WITH_US);
        foreach ($draft['lines'] as &$line) {
            $place = $old[$codes[$line['override']] ?? ''] ?? null;
            if ($place && ! $isOurs) {
                $line = ['account' => self::VICOBA_PLACES[$place], 'override' => null] + $line;
            }
        }

        return $draft;
    }

    /** The newest journal of something that can happen more than once, such as a loan written off, taken back and written off again. */
    public function newest(string $type, int $id): ?JournalEntry
    {
        return JournalEntry::withoutGlobalScopes()->where('reference_type', $type)->where('reference_id', $id)->latest('id')->first();
    }

    /**
     * Money spent, or a debt such as tax or social security paid off.
     *
     * @return Draft
     */
    public function expense(Expense $expense): array
    {
        return $this->draft('expense', $expense->id, $expense->institution_id, $expense->branch_id, $expense->expense_date->toDateString(), 'Expense: '.$expense->description, $expense->created_by, [
            ...$this->costLines($expense),
            $this->credit($this->cashAccount($expense->payment_method), (float) $expense->amount - (float) $expense->tax_withheld - (float) $expense->vat_withheld, $expense->payee ? 'Paid to '.$expense->payee : 'Paid out'),
            ...$this->keptLines($expense, 'the payment'),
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
            ...$this->costLines($bill),
            $this->credit(self::SUPPLIERS_PAYABLE, (float) $bill->amount, 'Owed to '.$bill->supplier),
        ]);
    }

    /** @return Draft */
    public function supplierPayment(SupplierPayment $payment): array
    {
        $bill = $payment->bill;

        return $this->draft('supplier_payment', $payment->id, $payment->institution_id, $bill->branch_id, $payment->paid_on->toDateString(), "Bill {$bill->bill_no} paid, {$bill->supplier}", $payment->created_by, [
            $this->debit(self::SUPPLIERS_PAYABLE, (float) $payment->amount, 'Paid to '.$bill->supplier),
            $this->credit($this->cashAccount($payment->payment_method), (float) $payment->amount - $payment->tax_withheld - $payment->vat_withheld, 'Paid to '.$bill->supplier),
            ...$this->keptLines($payment, $bill->supplier),
        ]);
    }

    /**
     * What was bought: a cost now, or paid ahead for the months to come. VAT that TRA gives back is no cost.
     *
     * @return list<Line>
     */
    private function costLines(Expense|SupplierBill $of): array
    {
        $isAhead = $of->spread_months > 1;

        return [
            $this->debit($isAhead ? self::PREPAID : '', $of->costAmount(), $of->description, $isAhead ? null : $of->coa_id),
            $this->debit(self::VAT_RECEIVABLE, (float) $of->amount - $of->costAmount(), 'VAT to claim'),
        ];
    }

    /** @return list<Line> */
    private function keptLines(Expense|SupplierPayment $of, string $from): array
    {
        return [
            $this->credit(self::WITHHOLDING_TAX, (float) $of->tax_withheld, 'Tax kept back from '.$from),
            $this->credit(self::WITHHELD_VAT, (float) $of->vat_withheld, 'VAT kept back from '.$from),
        ];
    }

    /** @return Draft */
    public function prepaidRelease(PrepaidRelease $release, string $date): array
    {
        $cost = $release->cost;

        return $this->draft('prepaid_release', $release->id, $release->institution_id, $cost->branch_id, $date, "Cost of {$release->month}, paid ahead: {$cost->name}", $release->created_by, [
            $this->debit('', $release->amount, $cost->name, $cost->coa_id),
            $this->credit(self::PREPAID, $release->amount, 'Paid ahead, used now'),
        ]);
    }

    /**
     * Tax handed to the revenue authority. For VAT, what suppliers charged us is set against what we owe first.
     *
     * @return Draft
     */
    public function taxPayment(TaxPayment $payment): array
    {
        [$account, $name] = match ($payment->tax) {
            WithheldTax::INCOME => [self::WITHHOLDING_TAX, 'Withholding tax'], WithheldTax::VAT => [self::WITHHELD_VAT, 'Withheld VAT'],
            'vat' => [self::VAT_PAYABLE, 'VAT'], 'excise' => [self::EXCISE_PAYABLE, 'Excise duty'], default => [self::INCOME_TAX_PAYABLE, 'Income tax'],
        };

        return $this->draft('tax_payment', $payment->id, $payment->institution_id, null, $payment->paid_on->toDateString(), "{$name} of {$payment->period}", $payment->created_by, [
            $this->debit($account, $payment->amount + $payment->input_used, $name.' handed over'),
            $payment->input_used >= 0 ? $this->credit(self::VAT_RECEIVABLE, $payment->input_used, 'VAT charged to us, set against it') : $this->debit(self::VAT_RECEIVABLE, -$payment->input_used, 'VAT given back earlier'),
            $this->credit($this->cashAccount($payment->payment_method), $payment->amount, 'Paid to the revenue authority'),
        ]);
    }

    /**
     * Fees are charged with the tax in them. Once a month that part leaves income and becomes a debt.
     *
     * @param  array<int, float>  $byAccount  Income account => tax in it, below zero when a fee was given back later.
     * @return Draft
     */
    public function feeTax(int $institutionId, string $tax, string $month, array $byAccount, string $date): array
    {
        $total = round(array_sum($byAccount), 2);
        $code = $tax === 'vat' ? self::VAT_PAYABLE : self::EXCISE_PAYABLE;

        return $this->draft('fee_tax', (int) str_replace('-', '', $month), $institutionId, null, $date, ($tax === 'vat' ? 'VAT' : 'Excise duty')." in the fees of {$month}", null, [
            ...$this->linesOf($byAccount, 'Tax in the fees'),
            $total >= 0 ? $this->credit($code, $total, 'Owed to the revenue authority') : $this->debit($code, -$total, 'Fees given back'),
        ]);
    }

    /** @return Draft */
    public function incomeTax(int $institutionId, int $year, float $change, string $date, ?int $createdBy): array
    {
        return $this->draft('income_tax', $year, $institutionId, null, $date, "Income tax of {$year}", $createdBy, $change >= 0
            ? [$this->debit(self::INCOME_TAX, $change, 'Income tax'), $this->credit(self::INCOME_TAX_PAYABLE, $change, 'Owed to the revenue authority')]
            : [$this->debit(self::INCOME_TAX_PAYABLE, -$change, 'Less than expected'), $this->credit(self::INCOME_TAX, -$change, 'Income tax')]);
    }

    /** @return Draft */
    public function gatewayFee(GatewayPayout $payout): array
    {
        return $this->draft('gateway_fee', $payout->id, $payout->institution_id, $payout->loan?->branch_id, today()->toDateString(), 'Cost of sending the money of '.$payout->loan?->loan_no, $payout->created_by, [
            $this->debit(self::BANK_CHARGES, $payout->fee, 'ClickPesa'),
            $this->credit($this->cashAccount('Clickpesa'), $payout->fee, 'ClickPesa', $payout->sending?->coa_id),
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
    public function charge(ChargeApplication $application, Loan|SavingsAccount|Client $on): array
    {
        $from = ! $on instanceof SavingsAccount
            ? $this->debit($this->cashAccount($application->payment_method), (float) $application->amount, 'Charge received')
            : $this->debit(self::CLIENT_SAVINGS, (float) $application->amount, 'Charge taken from savings', $on->product?->coa_liability);

        return [
            ...$this->draft('charge', $application->id, $on->institution_id, $on->branch_id, $application->collected_at->toDateString(), $application->charge->name.' - '.match (true) {
                $on instanceof Loan => $on->loan_no,
                $on instanceof Client => $on->client_no,
                default => $on->account_no,
            }, $application->created_by, [
                $from, $this->chargeIncome($application),
            ]),
            'loan_id' => $on instanceof Loan ? $on->id : null,
            'client_id' => $on instanceof Client ? $on->id : $on->client_id,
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
            $this->debit(self::FIXED_ASSETS, $cost, $asset->name, $asset->coa_id),
            $this->credit($this->cashAccount($asset->payment_method), $cost, 'Paid for '.$asset->name),
        ]);
    }

    /** @return Draft */
    public function assetDepreciation(AssetDepreciation $depreciation, string $date): array
    {
        return $this->assetDraft($depreciation->asset, 'asset_depreciation', $depreciation->id, $date, "Depreciation {$depreciation->month}: ", $depreciation->created_by, [
            $this->debit(self::DEPRECIATION, (float) $depreciation->amount, 'Depreciation'),
            $this->credit(self::ACCUMULATED_DEPRECIATION, (float) $depreciation->amount, 'Depreciation', $depreciation->asset->accumulated_coa_id),
        ]);
    }

    /** @return Draft */
    public function assetDisposal(FixedAsset $asset, ?int $createdBy): array
    {
        $proceeds = (float) $asset->disposal_proceeds;
        $result = round($proceeds - $asset->bookValue(), 2);

        return $this->assetDraft($asset, 'asset_disposal', $asset->id, $asset->disposed_on->toDateString(), 'Disposal of ', $createdBy, [
            $this->debit(self::ACCUMULATED_DEPRECIATION, $asset->accumulated(), 'Depreciation taken off the books', $asset->accumulated_coa_id),
            $this->debit($this->cashAccount($asset->disposal_method), $proceeds, 'Received for '.$asset->name),
            $result < 0 ? $this->debit(self::DISPOSAL_LOSS, -$result, 'Loss on disposal') : $this->credit(self::DISPOSAL_GAIN, $result, 'Gain on disposal'),
            $this->credit(self::FIXED_ASSETS, (float) $asset->cost, $asset->name, $asset->coa_id),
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
            GoodsLoans::LATER => self::SUPPLIERS_PAYABLE,
            default => self::CASH,
        };
    }

    /** Use the product's own account when it belongs to the institution, else the standard one. */
    private function accountId(int $institutionId, string $code, ?int $override, ?int $branchId = null): int
    {
        $accounts = fn () => Coa::withoutGlobalScopes()->where('institution_id', $institutionId);
        $isMoney = in_array($code, MoneyAccounts::CODES, true);
        if ($isMoney && $override && $this->money->isChosen($institutionId, $code)) {
            $override = null;
        }

        if ($override && $accounts()->whereKey($override)->exists()) {
            return $override;
        }
        if ($isMoney && $account = $this->money->accountFor($institutionId, $code, $branchId)) {
            return $account;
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
