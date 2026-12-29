<?php

namespace App\Support;

use App\Models\Client;
use App\Models\CreditLine;
use App\Models\ExtraField;
use App\Models\ExtraForm;
use App\Models\FixedDeposit;
use App\Models\JournalEntryLine;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RecurringDeposit;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\ShareAccount;
use App\Models\User;

/**
 * What an own report can be made of. Only what is listed here can be asked for, so a report
 * never reaches another institution or a column that is nobody's business.
 *
 * @phpstan-type Source array{name: string, model: class-string, joins: list<array{0: string, 1: string, 2: string}>, columns: array<string, array{0: string, 1: string, 2: string}>, where?: list<string>, can?: string}
 */
class ReportSources
{
    private const CLIENT = [
        'client_no' => ['Client number', 'clients.client_no', 'text'], 'client_name' => ['Client', "clients.first_name || ' ' || clients.last_name", 'text'], 'gender' => ['Gender', 'clients.gender', 'text'], 'phone' => ['Phone', 'clients.phone', 'text'],
    ];

    private const BRANCH = ['branch' => ['Branch', 'branches.name', 'text']];

    /** @return array<string, Source> */
    public static function all(): array
    {
        $loan = [
            'loan_no' => ['Loan number', 'loans.loan_no', 'text'], 'product' => ['Loan product', 'loan_products.name', 'text'], 'officer' => ['Loan officer', 'users.name', 'text'], 'loan_status' => ['Loan status', 'loans.status', 'text'],
        ];
        $loanJoins = [['loans', 'loans.id', 'LOAN'], ['clients', 'clients.id', 'loans.client_id'], ['loan_products', 'loan_products.id', 'loans.product_id'], ['branches', 'branches.id', 'loans.branch_id'], ['users', 'users.id', 'loans.loan_officer_id']];
        $of = fn (string $table): array => array_map(fn (array $join) => str_replace('LOAN', $table.'.loan_id', $join), $loanJoins);

        return [
            'clients' => ['name' => 'Clients', 'model' => Client::class, 'joins' => [['branches', 'branches.id', 'clients.branch_id'], ['regions', 'regions.id', 'clients.region_id'], ['districts', 'districts.id', 'clients.district_id'], ['sectors', 'sectors.id', 'clients.sector_id']], 'columns' => self::CLIENT + self::BRANCH + [
                'born' => ['Date of birth', 'clients.date_of_birth', 'date'], 'region' => ['Region', 'regions.name', 'text'], 'district' => ['District', 'districts.name', 'text'], 'sector' => ['Sector', 'sectors.name', 'text'], 'occupation' => ['Occupation', 'clients.occupation', 'text'],
                'income' => ['Monthly income', 'clients.monthly_income', 'money'], 'expenses' => ['Monthly expenses', 'clients.monthly_expenses', 'money'], 'active' => ['Active', 'clients.is_active', 'yes'], 'disability' => ['Has a disability', 'clients.has_disability', 'yes'], 'added' => ['Added on', 'clients.created_at', 'date'],
                'loans' => ['Number of loans', '(select count(*) from loans l where l.client_id = clients.id)', 'number'],
            ]],
            'loans' => ['name' => 'Loans', 'model' => Loan::class, 'joins' => array_slice($loanJoins, 1), 'columns' => $loan + self::CLIENT + self::BRANCH + [
                'applied' => ['Asked for', 'loans.applied_amount', 'money'], 'approved' => ['Approved', 'loans.approved_amount', 'money'], 'paid_out' => ['Paid out', 'loans.disbursed_amount', 'money'], 'rate' => ['Interest rate', 'loans.interest_rate', 'number'], 'tenor' => ['Installments', 'loans.tenor', 'number'],
                'applied_on' => ['Asked on', 'loans.application_date', 'date'], 'approved_on' => ['Approved on', 'loans.approval_date', 'date'], 'paid_out_on' => ['Paid out on', 'loans.disbursement_date', 'date'], 'ends_on' => ['Ends on', 'loans.maturity_date', 'date'], 'closed_on' => ['Closed on', 'loans.closed_date', 'date'],
                'days_late' => ['Days late', 'loans.days_overdue', 'number'], 'class' => ['Class', 'loans.classification', 'text'], 'purpose' => ['Purpose', 'loans.purpose', 'text'], 'fees' => ['Processing fee', 'loans.processing_fee', 'money'],
                'principal_left' => ['Principal owed', self::left('principal'), 'money'], 'interest_left' => ['Interest owed', self::left('interest'), 'money'], 'owed' => ['Owed in all', '(select coalesce(sum(s.balance), 0) from repayment_schedules s where s.loan_id = loans.id)', 'money'],
                'received' => ['Received', '(select coalesce(sum(r.amount), 0) from loan_repayments r where r.loan_id = loans.id and r.reversed_at is null)', 'money'],
                'category' => ['Loan category', '(select c.name from loan_categories c where c.id = loan_products.loan_category_id)', 'text'], 'brought_by' => ['Brought by', '(select o.name from originators o where o.id = loans.originator_id)', 'text'], 'commission' => ['Commission', 'loans.originator_commission', 'money'],
            ]],
            'credit_lines' => ['name' => 'Credit lines', 'model' => CreditLine::class, 'joins' => [['clients', 'clients.id', 'credit_lines.client_id'], ['loan_products', 'loan_products.id', 'credit_lines.product_id'], ['branches', 'branches.id', 'credit_lines.branch_id']], 'columns' => ['line' => ['Line', 'credit_lines.line_no', 'text'], 'product' => ['Loan product', 'loan_products.name', 'text'], 'limit' => ['Limit', 'credit_lines.limit_amount', 'money'],
                'starts_on' => ['Starts on', 'credit_lines.starts_on', 'date'], 'ends_on' => ['Ends on', 'credit_lines.ends_on', 'date'], 'line_status' => ['Status', 'credit_lines.status', 'text'], 'taken' => ['Taken in all', '(select coalesce(sum(l.disbursed_amount), 0) from loans l where l.credit_line_id = credit_lines.id)', 'money']] + self::CLIENT + self::BRANCH],
            'leads' => ['name' => 'Leads', 'can' => 'clients.manage', 'model' => Lead::class, 'joins' => [['loan_products', 'loan_products.id', 'leads.product_id'], ['branches', 'branches.id', 'leads.branch_id'], ['users', 'users.id', 'leads.assigned_to'], ['originators', 'originators.id', 'leads.originator_id']], 'columns' => ['lead' => ['Name', "leads.first_name || ' ' || leads.last_name", 'text'], 'lead_phone' => ['Phone', 'leads.phone', 'text'], 'product' => ['Loan wanted', 'loan_products.name', 'text'],
                'amount' => ['Amount', 'leads.amount', 'money'], 'source' => ['How they came', 'leads.source', 'text'], 'brought_by' => ['Brought by', 'originators.name', 'text'], 'officer' => ['Followed by', 'users.name', 'text'], 'lead_status' => ['Status', 'leads.status', 'text'], 'why_not' => ['Why not', 'leads.lost_reason', 'text'], 'came_on' => ['Came on', 'leads.created_at', 'date'], 'month' => ['Month', self::month('leads.created_at'), 'text']] + self::BRANCH],
            'shares' => ['name' => 'Member shares', 'can' => 'savings.view', 'model' => ShareAccount::class, 'joins' => [['clients', 'clients.id', 'share_accounts.client_id'], ['share_products', 'share_products.id', 'share_accounts.share_product_id'], ['branches', 'branches.id', 'share_accounts.branch_id']], 'columns' => ['account' => ['Account', 'share_accounts.account_no', 'text'], 'kind' => ['Shares of', 'share_products.name', 'text'], 'shares' => ['Shares', 'share_accounts.shares', 'number'], 'paid_in' => ['Paid in', 'share_accounts.paid_in', 'money']] + self::CLIENT + self::BRANCH],
            'payments' => ['name' => 'Loan payments', 'model' => LoanRepayment::class, 'where' => ['loan_repayments.reversed_at'], 'joins' => $of('loan_repayments'), 'columns' => ['receipt' => ['Receipt', 'loan_repayments.payment_no', 'text'], 'paid_on' => ['Paid on', 'loan_repayments.payment_date', 'date'], 'month' => ['Month', self::month('loan_repayments.payment_date'), 'text'],
                'amount' => ['Amount', 'loan_repayments.amount', 'money'], 'principal' => ['Principal', 'loan_repayments.principal', 'money'], 'interest' => ['Interest', 'loan_repayments.interest', 'money'], 'fees' => ['Fees', 'loan_repayments.fees', 'money'], 'penalty' => ['Penalty', 'loan_repayments.penalty', 'money'], 'way' => ['Paid by', 'loan_repayments.payment_method', 'text']] + $loan + self::CLIENT + self::BRANCH],
            'installments' => ['name' => 'Installments', 'model' => RepaymentSchedule::class, 'joins' => $of('repayment_schedules'), 'columns' => ['number' => ['Installment', 'repayment_schedules.installment_no', 'number'], 'due_on' => ['Due on', 'repayment_schedules.due_date', 'date'], 'month' => ['Month', self::month('repayment_schedules.due_date'), 'text'],
                'principal' => ['Principal', 'repayment_schedules.principal', 'money'], 'interest' => ['Interest', 'repayment_schedules.interest', 'money'], 'total' => ['Total', 'repayment_schedules.total', 'money'], 'left' => ['Still owed', 'repayment_schedules.balance', 'money']] + $loan + self::CLIENT + self::BRANCH],
            'savings' => ['name' => 'Savings accounts', 'can' => 'savings.view', 'model' => SavingsAccount::class, 'joins' => [['clients', 'clients.id', 'savings_accounts.client_id'], ['savings_products', 'savings_products.id', 'savings_accounts.product_id'], ['branches', 'branches.id', 'savings_accounts.branch_id']], 'columns' => ['account' => ['Account', 'savings_accounts.account_no', 'text'], 'savings_product' => ['Savings product', 'savings_products.name', 'text'],
                'balance' => ['Balance', 'savings_accounts.balance', 'money'], 'held' => ['Held', 'savings_accounts.held_amount', 'money'], 'savings_status' => ['Account status', 'savings_accounts.status', 'text'], 'sleeping' => ['Sleeping', 'savings_accounts.is_dormant', 'yes'], 'opened_on' => ['Opened on', 'savings_accounts.opened_at', 'date']] + self::CLIENT + self::BRANCH],
            'savings_movements' => ['name' => 'Savings movements', 'can' => 'savings.view', 'model' => SavingsTransaction::class, 'joins' => [['savings_accounts', 'savings_accounts.id', 'savings_transactions.savings_account_id'], ['clients', 'clients.id', 'savings_accounts.client_id'], ['savings_products', 'savings_products.id', 'savings_accounts.product_id'], ['branches', 'branches.id', 'savings_accounts.branch_id']], 'columns' => [
                'moved_on' => ['Date', 'savings_transactions.created_at', 'date'], 'month' => ['Month', self::month('savings_transactions.created_at'), 'text'], 'kind' => ['Kind', 'savings_transactions.type', 'text'], 'amount' => ['Amount', 'savings_transactions.amount', 'money'], 'account' => ['Account', 'savings_accounts.account_no', 'text'], 'savings_product' => ['Savings product', 'savings_products.name', 'text']] + self::CLIENT + self::BRANCH],
            'fixed_deposits' => ['name' => 'Fixed deposits', 'can' => 'savings.view', 'model' => FixedDeposit::class, 'joins' => [['clients', 'clients.id', 'fixed_deposits.client_id'], ['branches', 'branches.id', 'fixed_deposits.branch_id']], 'columns' => ['deposit' => ['Deposit', 'fixed_deposits.deposit_no', 'text'], 'amount' => ['Amount', 'fixed_deposits.principal_amount', 'money'], 'rate' => ['Interest rate', 'fixed_deposits.interest_rate', 'number'], 'starts_on' => ['Starts on', 'fixed_deposits.start_date', 'date'], 'ends_on' => ['Ends on', 'fixed_deposits.maturity_date', 'date'], 'deposit_status' => ['Status', 'fixed_deposits.status', 'text'], 'interest' => ['Interest expected', 'fixed_deposits.expected_interest', 'money']] + self::CLIENT + self::BRANCH],
            'recurring_deposits' => ['name' => 'Recurring deposits', 'can' => 'savings.view', 'model' => RecurringDeposit::class, 'joins' => [['clients', 'clients.id', 'recurring_deposits.client_id'], ['branches', 'branches.id', 'recurring_deposits.branch_id']], 'columns' => ['deposit' => ['Deposit', 'recurring_deposits.deposit_no', 'text'], 'installment' => ['Contribution', 'recurring_deposits.installment_amount', 'money'], 'saved' => ['Saved so far', 'recurring_deposits.balance', 'money'], 'ends_on' => ['Ends on', 'recurring_deposits.maturity_date', 'date'], 'deposit_status' => ['Status', 'recurring_deposits.status', 'text']] + self::CLIENT + self::BRANCH],
            'books' => ['name' => 'Posted journals', 'can' => 'accounting.manage', 'model' => JournalEntryLine::class, 'joins' => [['journal_entries', 'journal_entries.id', 'journal_entry_lines.journal_id'], ['coas', 'coas.id', 'journal_entry_lines.coa_id'], ['branches', 'branches.id', 'journal_entries.branch_id']], 'columns' => ['journal' => ['Journal', 'journal_entries.journal_no', 'text'], 'posted_on' => ['Date', 'journal_entries.entry_date', 'date'], 'month' => ['Month', self::month('journal_entries.entry_date'), 'text'],
                'code' => ['Account code', 'coas.code', 'text'], 'account' => ['Account', 'coas.name', 'text'], 'type' => ['Account type', 'coas.type', 'text'], 'debit' => ['Debit', 'journal_entry_lines.debit', 'money'], 'credit' => ['Credit', 'journal_entry_lines.credit', 'money'], 'memo' => ['Note', 'journal_entry_lines.memo', 'text']] + self::BRANCH],
        ];
    }

    /** @return array<string, Source> The sources that a member of staff may look into. */
    public static function for(User $user): array
    {
        return array_filter(self::all(), fn (array $source) => ! isset($source['can']) || $user->can($source['can']));
    }

    /**
     * A source with the own fields of the institution added. A form with many rows has no one answer, so it stays out.
     *
     * @return Source|null
     */
    public static function find(string $key): ?array
    {
        $source = self::all()[$key] ?? null;
        $kind = ['clients' => 'client', 'loans' => 'loan', 'savings' => 'savings'][$key] ?? null;
        if ($source && $kind) {
            foreach (ExtraForm::with('fields')->where('kind', $kind)->where('is_active', true)->where('many', false)->get() as $form) {
                foreach ($form->fields as $field) {
                    $source['columns']['x'.$field->id] = [$field->label, 'extra:'.$form->id.':'.$field->key(), self::typeOf($field)];
                }
            }
        }

        return $source;
    }

    private static function typeOf(ExtraField $field): string
    {
        return ['number' => 'number', 'date' => 'date', 'yes' => 'yes'][$field->type] ?? 'text';
    }

    private static function left(string $part): string
    {
        return "(select coalesce(sum(s.{$part} - s.paid_{$part}), 0) from repayment_schedules s where s.loan_id = loans.id)";
    }

    private static function month(string $column): string
    {
        return "substr({$column}, 1, 7)";
    }
}
