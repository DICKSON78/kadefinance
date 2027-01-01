<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Collateral;
use App\Models\CollateralType;
use App\Models\Collection as FollowUp;
use App\Models\Complaint;
use App\Models\FixedDeposit;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Insurance;
use App\Models\Insurer;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanFundAccount;
use App\Models\LoanProduct;
use App\Models\PayrollExtra;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\Plan;
use App\Models\RecurringDeposit;
use App\Models\SavingsProduct;
use App\Models\Sector;
use App\Models\StaffAdvance;
use App\Models\StaffAppraisal;
use App\Models\StaffBenefit;
use App\Models\StaffClaim;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Models\StaffRecord;
use App\Models\StrLog;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Payroll;
use App\Services\StaffRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * How each kind of record may be changed and deleted. One place, so that no screen
 * can delete something the books or a customer's history still need.
 *
 * model, name      the record and what people call it
 * ability, own     who may touch it; `own` also lets a person handle their own request
 * app              app that must be installed; `platform` marks lists shared by every institution
 * title            how one record is named in messages and in the audit trail
 * used             "table.column" => what those rows are called; any row keeps the record. Absent: never deleted here
 * instead          what to do when it is kept
 * kept, locked     why it may not be deleted, or changed, in its present state
 * before           clears what only exists because of the record
 * fields, saving   the edit form, and how its values are stored
 * back             page to return to
 */
class Records
{
    private const OPEN_LOAN = ['Pending', 'Approved', 'Disbursed', 'Active'];

    public static function exists(string $kind): bool
    {
        return array_key_exists($kind, self::all());
    }

    /** @return array<string, mixed> */
    public static function get(string $kind): array
    {
        return self::all()[$kind];
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return once(fn (): array => [
            ...self::lending(),
            ...self::savings(),
            ...self::books(),
            ...self::staff(),
            ...self::compliance(),
            ...self::insurance(),
            ...self::platform(),
        ]);
    }

    /** @return array<string, array<string, mixed>> */
    private static function lending(): array
    {
        $name = fn (Model $record): string => (string) $record->name;

        return [
            'client' => [
                'model' => Client::class, 'name' => 'client', 'ability' => 'clients.manage', 'title' => fn (Client $client) => $client->full_name,
                'used' => [
                    'loans.client_id' => 'loans', 'loan_co_borrowers.client_id' => 'loans', 'credit_lines.client_id' => 'credit lines', 'share_accounts.client_id' => 'shares', 'savings_accounts.client_id' => 'savings accounts', 'fixed_deposits.client_id' => 'deposits', 'recurring_deposits.client_id' => 'deposits',
                    'clickpesa_transactions.client_id' => 'phone payments', 'journal_entry_lines.client_id' => 'entries in the books', 'complaints.client_id' => 'complaints', 'str_logs.client_id' => 'compliance reports',
                    'credit_scores.client_id' => 'credit assessments',
                    'vicoba_loans.client_id' => 'VICOBA records', 'vicoba_loan_repayments.client_id' => 'VICOBA records', 'vicoba_meeting_items.client_id' => 'VICOBA records', 'vicoba_fund_ledger.client_id' => 'VICOBA records',
                ],
                'instead' => 'Edit the client and set the status to inactive.',
                'before' => function (Client $client): void {
                    DB::table('group_members')->where('client_id', $client->id)->delete();
                    DB::table('center_members')->where('client_id', $client->id)->delete();
                },
                'back' => fn () => route('clients.index'),
            ],
            'group' => [
                'model' => Group::class, 'name' => 'group', 'ability' => 'clients.manage', 'title' => $name,
                'used' => [
                    'loans.group_id' => 'loans', 'vicoba_meetings.group_id' => 'meetings', 'vicoba_loans.group_id' => 'member loans',
                    'vicoba_loan_repayments.group_id' => 'member loans', 'vicoba_fund_ledger.group_id' => 'money in its fund',
                ],
                'instead' => 'Edit the group and make it inactive.',
                'kept' => fn (Group $group) => (float) $group->loan_fund != 0.0 || (float) $group->social_fund != 0.0
                    || DB::table('group_members')->where('group_id', $group->id)->where(fn ($member) => $member->where('share_capital', '>', 0)->orWhere('social_fund', '>', 0))->exists()
                    ? "{$group->name} holds its members’ money, so it is kept." : null,
                'back' => fn (Group $group) => $group->is_vicoba && Auth::user()->can('vicoba.manage') ? route('vicoba.index') : route('clients.groups'),
            ],
            'guarantor' => [
                'model' => Guarantor::class, 'name' => 'guarantor', 'ability' => 'clients.manage', 'title' => fn (Guarantor $guarantor) => $guarantor->full_name,
                'used' => ['loans.guarantor1_id' => 'loans', 'loans.guarantor2_id' => 'loans'], 'instead' => 'Edit the guarantor and switch them off.',
            ],
            'center' => [
                'model' => Center::class, 'name' => 'center', 'ability' => 'clients.manage', 'title' => $name,
                'used' => ['center_members.center_id' => 'members', 'center_meetings.center_id' => 'meetings', 'groups.center_id' => 'groups'], 'instead' => 'Switch the center off.',
                'back' => fn () => route('centers.index'),
            ],
            'center-meeting' => [
                'model' => CenterMeeting::class, 'name' => 'meeting', 'ability' => 'clients.manage',
                'title' => fn (CenterMeeting $meeting) => 'Meeting of '.$meeting->meeting_date->format('d M Y'),
                'used' => ['loan_repayments.center_meeting_id' => 'money collected', 'savings_transactions.center_meeting_id' => 'money collected'],
                'instead' => 'Edit it and set the status to cancelled if it did not happen.',
                'fields' => fn () => [
                    'meeting_date' => ['label' => 'Date', 'type' => 'date', 'rules' => ['required', 'date']],
                    'meeting_time' => ['label' => 'Time', 'type' => 'time', 'rules' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/']],
                    'status' => ['label' => 'Status', 'options' => self::options(['Scheduled', 'In_Progress', 'Completed', 'Cancelled']), 'rules' => ['required']],
                    'notes' => ['label' => 'Notes', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:2000']],
                ],
                'back' => fn (CenterMeeting $meeting) => route('centers.meetings', $meeting->center_id),
            ],
            'loan' => [
                'model' => Loan::class, 'name' => 'loan application', 'ability' => 'loans.apply', 'title' => fn (Loan $loan) => $loan->loan_no,
                'used' => ['loan_repayments.loan_id' => 'repayments', 'clickpesa_transactions.loan_id' => 'phone payments', 'journal_entry_lines.loan_id' => 'entries in the books'],
                'kept' => fn (Loan $loan) => $loan->status === 'Pending' ? null : 'Only an application that nobody has decided on can be deleted.',
                'before' => function (Loan $loan): void {
                    $loan->schedules()->delete();
                    $loan->charges()->delete();
                },
                'back' => fn () => route('loans.applications'),
            ],
            'loan-product' => [
                'model' => LoanProduct::class, 'name' => 'loan product', 'ability' => 'loans.products', 'title' => $name, 'used' => ['loans.product_id' => 'loans'],
                'instead' => 'Edit the product and switch it off.', 'back' => fn () => route('loans.products'),
                'before' => fn (LoanProduct $product) => DB::table('charges')->where('module', 'loan')->where('product_id', $product->id)->update(['is_active' => false]),
            ],
            'collateral' => [
                'model' => Collateral::class, 'name' => 'collateral', 'ability' => 'loans.apply', 'title' => fn (Collateral $collateral) => (string) $collateral->description, 'used' => [],
                'kept' => fn (Collateral $collateral) => $collateral->loan?->status === 'Pending' ? null : 'Collateral of a decided loan is kept on the register. Release it once the loan is paid.',
                'locked' => fn (Collateral $collateral) => $collateral->security_id ? 'This item follows the price of the security. Release it, or put up more.' : ($collateral->status === 'Active' && in_array($collateral->loan?->status, self::OPEN_LOAN, true) ? null : 'This collateral is no longer held for an open loan.'),
                'fields' => fn () => [
                    'collateral_type_id' => ['label' => 'Type', 'options' => CollateralType::orderBy('name')->pluck('name', 'id')->all(), 'rules' => ['required']],
                    'value' => ['label' => 'Value (TZS)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:1']],
                    'valuation_date' => ['label' => 'Valued on', 'type' => 'date', 'rules' => ['nullable', 'date', 'before_or_equal:today']],
                    'document_ref' => ['label' => 'Document number', 'rules' => ['nullable', 'string', 'max:255']],
                    'description' => ['label' => 'Description', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:500']],
                ],
                'back' => fn (Collateral $collateral) => route('loans.show', $collateral->loan_id).'#security',
            ],
            'follow-up' => [
                'model' => FollowUp::class, 'name' => 'follow-up', 'ability' => 'loans.follow_up', 'title' => fn (FollowUp $followUp) => $followUp->strategy.' of '.$followUp->last_action_date?->format('d M Y'), 'used' => [],
                'kept' => self::othersFollowUp(...), 'locked' => self::othersFollowUp(...),
                'fields' => fn (FollowUp $followUp) => [
                    'strategy' => ['label' => 'How', 'options' => self::options(FollowUp::WAYS), 'rules' => ['required']],
                    'promise_date' => ['label' => 'Promised to pay on', 'type' => 'date', 'rules' => ['nullable', 'required_with:promise_amount', 'date', 'after_or_equal:'.$followUp->last_action_date->toDateString()]],
                    'promise_amount' => ['label' => 'Amount promised (TZS)', 'type' => 'number', 'rules' => ['nullable', 'required_with:promise_date', 'numeric', 'min:1']],
                    'last_action_note' => ['label' => 'What was said', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:500']],
                ],
                'back' => fn (FollowUp $followUp) => route('loans.show', $followUp->loan_id).'#follow',
            ],
            'insurer' => [
                'model' => Insurer::class, 'name' => 'insurer', 'ability' => 'insurance.manage', 'app' => 'insurance', 'title' => $name,
                'used' => ['insurance_claims.insurer_id' => 'claims', 'insurer_payments.insurer_id' => 'payments', 'loan_products.insurer_id' => 'loan products', 'loans.insurer_id' => 'loans'],
                'instead' => 'Edit the insurer and switch it off.',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function savings(): array
    {
        return [
            'savings-product' => [
                'model' => SavingsProduct::class, 'name' => 'savings product', 'ability' => 'savings.products', 'app' => 'savings', 'title' => fn (SavingsProduct $product) => $product->name,
                'used' => ['savings_accounts.product_id' => 'accounts', 'fixed_deposits.product_id' => 'deposits', 'recurring_deposits.product_id' => 'deposits', 'interest_postings.product_id' => 'interest already posted'],
                'instead' => 'Edit the product and switch it off.', 'back' => fn () => route('savings.products'),
            ],
            'fixed-deposit' => [
                'model' => FixedDeposit::class, 'name' => 'fixed deposit', 'ability' => 'savings.transact', 'app' => 'savings', 'title' => fn (FixedDeposit $deposit) => $deposit->deposit_no,
                'locked' => fn (FixedDeposit $deposit) => $deposit->status === 'Active' ? null : 'This deposit is no longer running.',
                'fields' => fn (FixedDeposit $deposit) => [
                    'at_maturity' => ['label' => 'On the last day', 'options' => FixedDeposit::AT_MATURITY, 'rules' => ['required', Rule::in(array_keys(FixedDeposit::AT_MATURITY)), fn (string $field, mixed $value, \Closure $fail) => ! $deposit->savings_account_id && in_array($value, ['savings', 'renew_principal'], true) ? $fail('This deposit has no savings account to pay into.') : null], 'hint' => 'The amount, rate and period were agreed with the client. To change them, close the deposit and open a new one.'],
                ],
                'back' => fn (FixedDeposit $deposit) => route('savings.fixed_deposits.show', $deposit),
            ],
            'recurring-deposit' => [
                'model' => RecurringDeposit::class, 'name' => 'recurring deposit', 'ability' => 'savings.transact', 'app' => 'savings', 'title' => fn (RecurringDeposit $deposit) => $deposit->deposit_no, 'used' => [],
                'kept' => fn (RecurringDeposit $deposit) => self::untouched($deposit) ? null : 'Money was already paid into this deposit. Close it instead.',
                'locked' => fn (RecurringDeposit $deposit) => self::untouched($deposit) ? null : 'Money was already paid in under these terms, so they stay.',
                'fields' => fn () => [
                    'installment_amount' => ['label' => 'Paid each month (TZS)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:1000']],
                    'interest_rate' => ['label' => 'Interest a year (%)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
                ],
                'saving' => function (RecurringDeposit $deposit, array $data): array {
                    $deposit->installments()->update(['amount' => $data['installment_amount']]);

                    return $data;
                },
                'back' => fn (RecurringDeposit $deposit) => $deposit->exists ? route('savings.recurring_deposits.show', $deposit) : route('savings.recurring_deposits'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function books(): array
    {
        return [
            'journal' => [
                'model' => JournalEntry::class, 'name' => 'journal entry', 'ability' => 'accounting.manage', 'app' => 'accounting', 'title' => fn (JournalEntry $journal) => $journal->journal_no, 'used' => [],
                'kept' => fn (JournalEntry $journal) => match (true) {
                    $journal->status !== 'Draft' => 'A journal that reached the books is voided, not deleted.',
                    $journal->reference_type !== null => 'The system wrote this journal. Correct the record it came from.',
                    default => null,
                },
                'back' => fn () => route('accounting.journals'),
            ],
            'account' => [
                'model' => Coa::class, 'name' => 'account', 'ability' => 'accounting.manage', 'app' => 'accounting', 'title' => fn (Coa $coa) => "{$coa->code} {$coa->name}",
                'used' => [
                    'journal_entry_lines.coa_id' => 'journal entries', 'coas.parent_id' => 'accounts under it', 'budgets.coa_id' => 'a budget', 'expenses.coa_id' => 'expenses', 'supplier_bills.coa_id' => 'supplier bills', 'prepaid_costs.coa_id' => 'costs paid ahead', 'fixed_assets.coa_id' => 'office assets', 'fixed_assets.accumulated_coa_id' => 'office assets',
                    'bank_reconciliations.coa_id' => 'reconciliations', 'payroll_payheads.coa_id' => 'payheads', 'charges.income_account_id' => 'charges', 'charges.receivable_account_id' => 'charges',
                    'loan_products.coa_loan_receivable' => 'loan products', 'loan_products.coa_interest_income' => 'loan products', 'loan_products.coa_fee_income' => 'loan products',
                    'loan_products.coa_penalty_income' => 'loan products', 'loan_products.coa_cash_account' => 'loan products',
                    'savings_products.coa_liability' => 'savings products', 'savings_products.coa_interest_expense' => 'savings products', 'savings_products.coa_cash_account' => 'savings products',
                ],
                'instead' => 'Edit the account and switch it off.',
                'kept' => fn (Coa $coa) => in_array((string) $coa->code, ChartOfAccounts::codes(), true) ? "{$coa->name} is one of the accounts the system posts to, so it is kept." : null, 'back' => fn () => route('accounting.coa'),
            ],
            'vendor' => [
                'model' => Vendor::class, 'name' => 'seller', 'ability' => 'vendors.manage', 'title' => fn (Vendor $vendor) => $vendor->name, 'used' => ['loans.vendor_id' => 'loans', 'supplier_bills.vendor_id' => 'bills', 'expenses.vendor_id' => 'expenses'],
                'instead' => 'Switch it off instead.', 'back' => fn () => route('loans.vendors'),
            ],
            'supplier-bill' => [
                'model' => SupplierBill::class, 'name' => 'bill', 'ability' => 'accounting.manage', 'app' => 'accounting', 'title' => fn (SupplierBill $bill) => "{$bill->supplier}, {$bill->bill_no}",
                'locked' => fn (SupplierBill $bill) => match (true) {
                    $bill->reversed_at !== null => 'This bill was reversed.', $bill->loan_id !== null => 'This bill follows the loan it is for.', default => null,
                },
                'fields' => fn (SupplierBill $bill) => [
                    'supplier' => ['label' => 'Supplier', 'rules' => ['required', 'string', 'max:255']],
                    'bill_no' => ['label' => 'Bill number', 'rules' => ['required', 'string', 'max:100', Rule::unique('supplier_bills')->where('institution_id', $bill->institution_id)->where('supplier', request('supplier'))->whereNull('reversed_at')->ignore($bill->id)]],
                    'due_date' => ['label' => 'Pay by', 'type' => 'date', 'rules' => ['required', 'date', 'after_or_equal:'.$bill->bill_date->toDateString()]],
                    'description' => ['label' => 'What for', 'rules' => ['required', 'string', 'max:255'], 'hint' => 'The amount, account and bill date are already in the books. If one is wrong, reverse the bill and record it again.'],
                ],
                'back' => fn () => route('accounting.bills'),
            ],
            'loan-fund-account' => [
                'model' => LoanFundAccount::class, 'name' => 'loan fund account', 'ability' => 'accounting.manage', 'app' => 'accounting', 'title' => fn (LoanFundAccount $account) => $account->name,
                'used' => ['loan_fund_transactions.loan_fund_account_id' => 'money movements'], 'instead' => 'Edit it and close it once it is empty.',
                'fields' => fn (LoanFundAccount $account) => [
                    'name' => ['label' => 'Name', 'rules' => ['required', 'string', 'max:255']],
                    'status' => ['label' => 'Status', 'options' => ['Active' => 'In use', 'Closed' => 'Closed'], 'rules' => ['required', fn (string $field, mixed $value, \Closure $fail) => $value === 'Closed' && (float) $account->balance != 0.0 ? $fail('Take the money out before closing the account.') : null]],
                    'description' => ['label' => 'Description', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
                ],
                'back' => fn () => route('accounting.loan_fund'),
            ],
            'charge' => [
                'model' => Charge::class, 'name' => 'charge', 'ability' => 'accounting.manage', 'app' => 'accounting', 'title' => fn (Charge $charge) => $charge->name,
                'used' => ['charge_applications.charge_id' => 'customers who were charged'], 'instead' => 'Turn it off.', 'back' => fn () => route('accounting.charges'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function staff(): array
    {
        $own = fn (User $user, Model $request): bool => $request->employee?->user_id === $user->id;
        $home = fn (string $route) => fn () => Auth::user()->can('hr.manage') ? route($route) : route('hr.me');
        $decided = fn (Model $request) => $request->status === 'Pending' ? null : 'This request has already been decided.';

        return [
            'leave' => [
                'model' => PayrollLeave::class, 'name' => 'leave request', 'ability' => 'hr.manage', 'own' => $own, 'used' => [], 'kept' => $decided, 'locked' => $decided,
                'title' => fn (PayrollLeave $leave) => "{$leave->leave_type} leave of {$leave->employee?->full_name}",
                'fields' => fn () => [
                    'leave_type' => ['label' => 'Type', 'options' => self::options(array_keys(LeaveRules::TYPES)), 'rules' => StaffRequests::leaveRules()['leave_type']],
                    'leave_from' => ['label' => 'First day', 'type' => 'date', 'rules' => StaffRequests::leaveRules()['leave_from']],
                    'leave_to' => ['label' => 'Last day', 'type' => 'date', 'rules' => StaffRequests::leaveRules()['leave_to']],
                    'expected_on' => ['label' => 'Day the birth was expected, for a premature birth', 'type' => 'date', 'rules' => StaffRequests::leaveRules()['expected_on']],
                    'reason' => ['label' => 'Reason', 'type' => 'textarea', 'rules' => StaffRequests::leaveRules()['reason']],
                ],
                'saving' => function (PayrollLeave $leave, array $data): array {
                    $data['total_days'] = (int) CarbonImmutable::parse($data['leave_from'])->diffInDays(CarbonImmutable::parse($data['leave_to'])) + 1;
                    app(StaffRequests::class)->ensureLeaveAllowed($leave->employee()->with('leaves')->firstOrFail(), $leave->fill($data));

                    return $data;
                },
                'back' => $home('hr.leaves'),
            ],
            'advance' => [
                'model' => StaffAdvance::class, 'name' => 'salary advance', 'ability' => 'hr.manage', 'own' => $own, 'used' => ['staff_advance_payments.advance_id' => 'payments'], 'kept' => $decided, 'locked' => $decided,
                'title' => fn (StaffAdvance $advance) => 'TZS '.number_format((float) $advance->amount)." for {$advance->employee?->full_name}",
                'fields' => fn () => [
                    'amount' => ['label' => 'Amount (TZS)', 'type' => 'number', 'rules' => StaffRequests::advanceRules()['amount']],
                    'months' => ['label' => 'Taken back over (months)', 'type' => 'number', 'rules' => StaffRequests::advanceRules()['months']],
                    'first_month' => ['label' => 'First salary to take from', 'type' => 'month', 'rules' => StaffRequests::advanceRules()['first_month']],
                    'reason' => ['label' => 'Reason', 'rules' => StaffRequests::advanceRules()['reason']],
                    'agreed' => ['label' => 'The employee agrees in writing that this is taken from the salary', 'type' => 'checkbox', 'rules' => StaffRequests::advanceRules()['agreed']],
                ],
                'saving' => fn (StaffAdvance $advance, array $data) => array_diff_key($data, ['agreed' => true]),
                'back' => $home('hr.advances'),
            ],
            'staff-pay' => [
                'model' => StaffPay::class, 'name' => 'change of salary', 'ability' => 'hr.manage', 'title' => fn (StaffPay $pay) => 'TZS '.number_format($pay->basic_salary)." of {$pay->employee?->full_name} from {$pay->effective_from->format('d M Y')}", 'used' => [],
                // What already counted stays as it was; only a raise still to come can be dropped.
                'locked' => fn (StaffPay $pay) => 'Write a new salary instead.', 'kept' => fn (StaffPay $pay) => $pay->effective_from->isFuture() ? null : 'This salary has already begun. Write a new one instead.',
                'fields' => fn () => [], 'back' => fn (StaffPay $pay) => route('hr.staff.show', $pay->employee_id).'#pay',
            ],
            'staff-benefit' => [
                'model' => StaffBenefit::class, 'name' => 'benefit', 'ability' => 'hr.manage', 'title' => fn (StaffBenefit $benefit) => "{$benefit->label()} of {$benefit->employee?->full_name}", 'used' => [],
                'kept' => fn (StaffBenefit $benefit) => PayrollSalary::where('employee_id', $benefit->employee_id)->where('payroll_month', '>=', $benefit->first_month)->whereIn('status', ['Approved', 'Paid'])->exists() ? 'It was taxed in approved salaries. Write its last month instead.' : null,
                'fields' => fn () => ['last_month' => ['label' => 'Last month it is given', 'type' => 'month', 'rules' => ['required', 'date_format:Y-m']]],
                'back' => fn (StaffBenefit $benefit) => route('hr.staff.show', $benefit->employee_id).'#pay',
            ],
            'staff-claim' => [
                'model' => StaffClaim::class, 'name' => 'expense claim', 'ability' => 'hr.manage', 'own' => $own, 'used' => [], 'kept' => $decided, 'locked' => $decided, 'title' => fn (StaffClaim $claim) => 'TZS '.number_format($claim->amount)." of {$claim->employee?->full_name}",
                'fields' => fn () => [
                    'description' => ['label' => 'What it was for', 'rules' => ['required', 'string', 'max:255']],
                    'spent_on' => ['label' => 'Date', 'type' => 'date', 'rules' => ['required', 'date', 'before_or_equal:today']],
                    'amount' => ['label' => 'Amount (TZS)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:1']],
                ],
                'back' => $home('hr.claims'),
            ],
            'appraisal' => [
                'model' => StaffAppraisal::class, 'name' => 'appraisal', 'ability' => 'hr.manage', 'used' => [], 'title' => fn (StaffAppraisal $one) => "{$one->title} of {$one->employee?->full_name}", 'locked' => fn (StaffAppraisal $one) => 'Open it instead.',
                'kept' => fn (StaffAppraisal $one) => $one->reviewed_at ? 'A finished review is kept.' : null, 'fields' => fn () => [], 'back' => fn () => route('hr.appraisals'),
            ],
            'job' => [
                'model' => JobOpening::class, 'name' => 'vacancy', 'ability' => 'hr.manage', 'used' => ['job_applicants.job_opening_id' => 'applicants'], 'instead' => 'Close it instead.', 'title' => fn (JobOpening $job) => $job->title,
                'fields' => fn () => HiringRules::opening(), 'back' => fn () => route('hr.jobs'),
            ],
            'applicant' => [
                'model' => JobApplicant::class, 'name' => 'applicant', 'ability' => 'hr.manage', 'used' => [], 'title' => fn (JobApplicant $one) => $one->full_name, 'kept' => fn (JobApplicant $one) => $one->employee_id ? 'This person was hired.' : null,
                'fields' => fn () => HiringRules::applicant(), 'back' => fn (JobApplicant $one) => route('hr.jobs.show', $one->job_opening_id),
            ],
            'staff-record' => [
                'model' => StaffRecord::class, 'name' => 'staff record', 'ability' => 'hr.manage', 'title' => fn (StaffRecord $record) => "{$record->type}: {$record->title}", 'used' => [],
                'fields' => fn () => [
                    'type' => ['label' => 'Type', 'options' => self::options(StaffRecord::TYPES), 'rules' => ['required']],
                    'happened_on' => ['label' => 'Date', 'type' => 'date', 'rules' => ['required', 'date', 'before_or_equal:today']],
                    'title' => ['label' => 'Title', 'rules' => ['required', 'string', 'max:255']],
                    'rating' => ['label' => 'Rating, 1 to 5', 'type' => 'number', 'rules' => ['nullable', 'integer', 'between:1,5']],
                    'details' => ['label' => 'Details', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:5000']],
                ],
                'back' => fn (StaffRecord $record) => route('hr.staff.show', $record->employee_id).'#records',
            ],
            'payroll-extra' => [
                'model' => PayrollExtra::class, 'name' => 'payment or deduction', 'ability' => 'payroll.manage', 'app' => 'payroll', 'used' => [], 'kept' => self::salaryApproved(...), 'locked' => self::salaryApproved(...),
                'title' => fn (PayrollExtra $extra) => "{$extra->kind} of {$extra->employee?->full_name}, {$extra->payroll_month}",
                'fields' => fn (PayrollExtra $extra) => [
                    ...(PayrollExtra::byTheHour($extra->kind)
                        ? ['hours' => ['label' => 'Hours', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:0.25', 'max:200']]]
                        : ['amount' => ['label' => 'Amount (TZS)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:1']]]),
                    'note' => ['label' => 'Note', 'rules' => [PayrollExtra::takes($extra->kind) ? 'required' : 'nullable', 'string', 'max:255']],
                ],
                'saving' => function (PayrollExtra $extra, array $data): array {
                    StaffRequests::ensureMayTouchPayOf(Auth::user(), $extra->employee);
                    if (isset($extra->rule()['quarter'])) {
                        $most = Payroll::mostForLoss(app(Payroll::class)->gross($extra->employee, $extra->payroll_month)) - (float) PayrollExtra::where('employee_id', $extra->employee_id)->where('payroll_month', $extra->payroll_month)->where('kind', $extra->kind)->whereKeyNot($extra->id)->sum('amount');
                        throw_if((float) $data['amount'] > $most, ValidationException::withMessages(['amount' => 'At most one quarter of the pay may be taken for a loss: TZS '.number_format(max(0, $most)).'.']));
                    }
                    if (isset($data['hours'])) {
                        PayrollExtra::ensureHoursAllowed($extra->employee, $extra->payroll_month, $extra->kind, (float) $data['hours'], $extra->id);
                        $data['amount'] = PayrollExtra::price($extra->employee, $extra->payroll_month, $extra->kind, (float) $data['hours']);
                    }

                    return $data;
                },
                'back' => fn (PayrollExtra $extra) => route('payroll.index', ['month' => $extra->payroll_month]).'#extras',
            ],
            'staff-loan' => [
                'model' => StaffLoan::class, 'name' => 'staff loan', 'ability' => 'payroll.manage', 'app' => 'payroll', 'title' => fn (StaffLoan $loan) => "{$loan->lender} loan of {$loan->employee?->full_name}",
                'used' => ['payroll_salary_breakdowns.staff_loan_id' => 'money taken from salaries'], 'instead' => 'Edit it and stop it.',
                'fields' => fn (StaffLoan $loan) => $loan->loan_id !== null ? [
                    'first_month' => ['label' => 'First salary to take from', 'type' => 'month', 'rules' => StaffLoan::rules()['first_month']],
                    'status' => ['label' => 'Status', 'options' => ['Active' => 'Taken from the salary', 'Stopped' => 'Stopped'], 'rules' => ['required']],
                ] : [
                    'lender' => ['label' => 'Lender', 'rules' => StaffLoan::rules()['lender']],
                    'reference_no' => ['label' => 'Reference number', 'rules' => StaffLoan::rules()['reference_no']],
                    'percent_of_basic' => ['label' => 'Taken each month, % of basic salary', 'type' => 'number', 'rules' => StaffLoan::rules()['percent_of_basic']],
                    'monthly_amount' => ['label' => 'Or a fixed amount (TZS)', 'type' => 'number', 'rules' => StaffLoan::rules()['monthly_amount']],
                    'opening_balance' => ['label' => 'Owed when deductions started (TZS)', 'type' => 'number', 'rules' => StaffLoan::rules()['opening_balance'], 'hint' => 'Deductions stop by themselves when this is paid. Leave empty if the lender has not said.'],
                    'first_month' => ['label' => 'First salary to take from', 'type' => 'month', 'rules' => StaffLoan::rules()['first_month']],
                    'status' => ['label' => 'Status', 'options' => ['Active' => 'Taken from the salary', 'Stopped' => 'Stopped'], 'rules' => ['required']],
                ],
                'back' => fn (StaffLoan $loan) => route('hr.staff.show', $loan->employee_id).'#pay',
            ],
            'payhead' => [
                'model' => PayrollPayhead::class, 'name' => 'payhead', 'ability' => 'payroll.manage', 'app' => 'payroll', 'title' => fn (PayrollPayhead $payhead) => $payhead->name,
                'used' => ['payroll_employee_payheads.payhead_id' => 'employees who get it', 'payroll_salary_breakdowns.payhead_id' => 'past salaries', 'payroll_payheads.percentage_of' => 'payheads worked out from it'],
                'instead' => 'Switch it off.',
                'kept' => fn (PayrollPayhead $payhead) => in_array($payhead->code, AppSetup::payheadCodes(), true) ? "{$payhead->name} is part of every payroll. Switch it off if you do not use it." : null,
                'back' => fn () => route('payroll.payheads'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function compliance(): array
    {
        return [
            // Neither can be deleted: the regulator may ask to see every one.
            'complaint' => [
                'model' => Complaint::class, 'name' => 'complaint', 'ability' => 'compliance.manage', 'app' => 'compliance', 'title' => fn (Complaint $complaint) => $complaint->complainant_name,
                'locked' => fn (Complaint $complaint) => $complaint->isOpen() ? null : 'This complaint was already answered.',
                'fields' => fn (Complaint $complaint) => [
                    'complainant_name' => ['label' => 'Name', 'rules' => ['required', 'string', 'max:255']],
                    'contact' => ['label' => 'Phone or email', 'rules' => ['nullable', 'string', 'max:120']],
                    'received_at' => ['label' => 'Received', 'type' => 'datetime-local', 'rules' => ['required', 'date', 'before_or_equal:now']],
                    'channel' => ['label' => 'How it came', 'options' => self::options(Complaint::CHANNELS, $complaint->channel), 'rules' => ['required']],
                    'category' => ['label' => 'About', 'options' => self::options(array_keys(Tenant::institution()?->isInsurer() ? Complaint::INSURER_TIMES : Complaint::LENDER_TIMES), $complaint->category), 'hint' => 'The time to answer follows it', 'rules' => ['required']],
                    'priority' => ['label' => 'Priority', 'options' => self::options(['Normal', 'High', 'Low'], $complaint->priority), 'rules' => ['required']],
                    'amount' => ['label' => 'Money it is about (TZS)', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0']],
                    'description' => ['label' => 'What happened', 'type' => 'textarea', 'rules' => ['required', 'string']],
                ],
                'back' => fn () => route('compliance.complaints'),
            ],
            'str' => [
                'model' => StrLog::class, 'name' => 'suspicious transaction', 'ability' => 'compliance.manage', 'app' => 'compliance', 'title' => fn (StrLog $str) => $str->reference_no,
                'locked' => fn (StrLog $str) => $str->status !== 'Filed' ? null : 'This report was already filed.',
                'fields' => fn () => [
                    'complainant_name' => ['label' => 'Person', 'rules' => ['nullable', 'string', 'max:255']],
                    'account_no' => ['label' => 'Account number', 'rules' => ['nullable', 'string', 'max:60']],
                    'transaction_date' => ['label' => 'Date of the transaction', 'type' => 'date', 'rules' => ['required', 'date', 'before_or_equal:today']],
                    'amount' => ['label' => 'Amount (TZS)', 'type' => 'number', 'rules' => ['required', 'numeric', 'min:0']],
                    'channel' => ['label' => 'How the money moved', 'rules' => ['nullable', 'string', 'max:40']],
                    'reason' => ['label' => 'Why it is suspicious', 'rules' => ['required', 'string', 'max:120']],
                    'description' => ['label' => 'Description', 'type' => 'textarea', 'rules' => ['nullable', 'string']],
                ],
                'back' => fn () => route('compliance.str'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function insurance(): array
    {
        $name = fn (Model $record): string => (string) $record->name;

        return [
            'ins-customer' => [
                'model' => Insurance\Customer::class, 'name' => 'customer', 'ability' => 'ins.underwrite', 'app' => 'insurer', 'title' => $name,
                'used' => ['ins_policies.customer_id' => 'policies or quotations'], 'back' => fn () => route('ins.customers.index'),
            ],
            'ins-product' => [
                'model' => Insurance\Product::class, 'name' => 'insurance product', 'ability' => 'ins.setup', 'app' => 'insurer', 'title' => $name,
                'used' => ['ins_policies.product_id' => 'policies or quotations'], 'instead' => 'Edit the product and stop selling it.', 'back' => fn () => route('ins.products.index'),
            ],
            'ins-intermediary' => [
                'model' => Insurance\Intermediary::class, 'name' => 'agent or broker', 'ability' => 'ins.setup', 'app' => 'insurer', 'title' => $name,
                'used' => ['ins_policies.intermediary_id' => 'policies or quotations', 'ins_settlements.intermediary_id' => 'commission payments'], 'instead' => 'Edit them and switch them off.',
            ],
            'ins-reinsurer' => [
                'model' => Insurance\Reinsurer::class, 'name' => 'reinsurer', 'ability' => 'ins.setup', 'app' => 'insurer', 'title' => $name,
                'used' => [
                    'ins_treaty_shares.reinsurer_id' => 'treaties', 'ins_policies.fac_reinsurer_id' => 'policies or quotations', 'ins_cessions.reinsurer_id' => 'premium shared',
                    'ins_claim_shares.reinsurer_id' => 'claims shared', 'ins_claim_cessions.reinsurer_id' => 'claims shared', 'ins_settlements.reinsurer_id' => 'payments',
                ],
                'instead' => 'Edit it and switch it off.',
            ],
            'ins-treaty' => [
                'model' => Insurance\Treaty::class, 'name' => 'treaty', 'ability' => 'ins.setup', 'app' => 'insurer', 'title' => $name,
                'fields' => fn (Insurance\Treaty $treaty) => array_filter([
                    'name' => ['label' => 'Name', 'rules' => ['required', 'string', 'max:255'], 'hint' => 'Rates and shares were agreed with the reinsurers. To change them, delete a treaty that was not used yet, or add a new one.'],
                    // The price of an excess of loss treaty is already spread over its dates.
                    'ends_on' => $treaty->kind === 'Excess of loss' ? null : ['label' => 'Last day', 'type' => 'date', 'rules' => ['required', 'date', 'after:'.$treaty->starts_on->toDateString()]],
                ]),
                'back' => fn () => route('ins.reinsurance', ['tab' => 'treaties']),
            ],
            'ins-quotation' => [
                'model' => Insurance\Policy::class, 'name' => 'quotation', 'ability' => 'ins.underwrite', 'app' => 'insurer', 'title' => fn (Insurance\Policy $policy) => (string) $policy->quote_no,
                'used' => ['ins_transactions.policy_id' => 'premium', 'ins_receipts.policy_id' => 'receipts', 'ins_claims.policy_id' => 'claims', 'ins_policies.renewed_from_id' => 'renewals'],
                'kept' => fn (Insurance\Policy $policy) => in_array($policy->status, Insurance\Policy::QUOTES, true) && $policy->policy_no === null ? null : 'An issued policy is cancelled, not deleted.',
                'back' => fn () => route('ins.quotes'),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function platform(): array
    {
        $name = fn (Model $record): string => (string) $record->name;

        return [
            'user' => [
                'model' => User::class, 'name' => 'user', 'ability' => 'users.manage', 'title' => $name,
                'used' => ['till_sessions.user_id' => 'a cashier till', 'loans.loan_officer_id' => 'loans', 'journal_entries.created_by' => 'entries in the books',
                    'loans.created_by' => 'loans', 'loans.approved_by' => 'loans', 'loans.disbursed_by' => 'loans', 'loan_repayments.created_by' => 'payments received', 'collections.collection_officer_id' => 'follow-ups',
                    'payroll_employees.user_id' => 'an employee file', 'documents.created_by' => 'documents',
                    'ins_policies.created_by' => 'policies', 'ins_receipts.created_by' => 'receipts', 'ins_claims.created_by' => 'claims'],
                'instead' => 'Edit the user and switch them off; they can no longer sign in.',
                'kept' => fn (User $user) => match (true) {
                    $user->id === Auth::id() => 'You cannot delete yourself.',
                    $user->isSuperAdmin() && ! Auth::user()?->isSuperAdmin() => 'Only the platform owner may delete this user.',
                    // Signing in is not work; anything else they did must keep its author.
                    DB::table('audit_logs')->where('user_id', $user->id)->whereNotIn('action', ['LOGIN', 'LOGOUT'])->exists() => "{$user->name} already did work in the system, and the audit trail needs their name. Edit the user and switch them off; they can no longer sign in.",
                    default => null,
                },
                'before' => fn (User $user) => $user->roles()->detach(),
                'back' => fn () => route('users.index'),
            ],
            'branch' => [
                'model' => Branch::class, 'name' => 'branch', 'ability' => 'branches.manage', 'title' => $name,
                'used' => [
                    'users.branch_id' => 'users', 'clients.branch_id' => 'clients', 'groups.branch_id' => 'groups', 'centers.branch_id' => 'centers', 'guarantors.branch_id' => 'guarantors', 'loans.branch_id' => 'loans',
                    'collaterals.branch_id' => 'collateral', 'savings_accounts.branch_id' => 'savings accounts', 'fixed_deposits.branch_id' => 'deposits', 'recurring_deposits.branch_id' => 'deposits',
                    'payroll_employees.branch_id' => 'employees', 'journal_entries.branch_id' => 'entries in the books', 'expenses.branch_id' => 'expenses', 'supplier_bills.branch_id' => 'supplier bills', 'fixed_assets.branch_id' => 'office assets',
                    'till_sessions.branch_id' => 'cashier tills', 'loan_fund_accounts.branch_id' => 'loan funds', 'bank_accounts.branch_id' => 'bank accounts',
                    'ins_customers.branch_id' => 'customers', 'ins_policies.branch_id' => 'policies', 'ins_receipts.branch_id' => 'receipts', 'ins_claims.branch_id' => 'claims',
                    // Without its branch a product or charge would open to every branch.
                    'charges.branch_id' => 'charges', 'coas.branch_id' => 'accounts', 'loan_products.branch_id' => 'loan products', 'savings_products.branch_id' => 'savings products',
                ],
                'instead' => 'Switch the branch off.',
                'kept' => fn (Branch $branch) => Branch::withoutGlobalScopes()->where('institution_id', $branch->institution_id)->whereKeyNot($branch->id)->exists() ? null : 'An institution needs at least one branch.',
                'back' => fn () => route('admin.branches'),
            ],
            'institution' => [
                'model' => Institution::class, 'name' => 'institution', 'ability' => 'platform.manage', 'platform' => true, 'title' => $name,
                'used' => [
                    'users.institution_id' => 'users', 'clients.institution_id' => 'clients', 'loans.institution_id' => 'loans', 'journal_entries.institution_id' => 'entries in the books',
                    'groups.institution_id' => 'groups', 'savings_accounts.institution_id' => 'savings accounts', 'payroll_employees.institution_id' => 'employees',
                    'ins_customers.institution_id' => 'customers', 'ins_policies.institution_id' => 'policies', 'clickpesa_transactions.institution_id' => 'payments',
                    'expenses.institution_id' => 'expenses', 'complaints.institution_id' => 'complaints', 'documents.institution_id' => 'documents', 'fixed_assets.institution_id' => 'office assets',
                ],
                'instead' => 'Switch the institution off.',
                'kept' => fn (Institution $institution) => DB::table('billing_invoices')->where('institution_id', $institution->id)->where('status', 'Paid')->exists() ? "{$institution->name} has paid invoices, so it is kept. Switch it off." : null,
                // Only what the system itself set up when the institution was added; the rest goes with it.
                'before' => function (Institution $institution): void {
                    foreach (['institution_apps', 'loan_products', 'savings_products', 'charges', 'payroll_payheads', 'paye_bands', 'provisioning_rules', 'accounting_periods', 'coas'] as $table) {
                        DB::table($table)->where('institution_id', $institution->id)->delete();
                    }
                },
                'back' => fn () => route('saas.institutions'),
            ],
            'plan' => [
                'model' => Plan::class, 'name' => 'plan', 'ability' => 'platform.manage', 'platform' => true, 'title' => $name, 'used' => ['subscriptions.plan_id' => 'subscriptions'], 'instead' => 'Deactivate it.',
                'kept' => fn (Plan $plan) => $plan->code === 'TRIAL' ? 'New institutions start on this plan, so it is kept.' : null, 'back' => fn () => route('saas.plans'),
            ],
            'sector' => [
                'model' => Sector::class, 'name' => 'sector', 'ability' => 'platform.manage', 'platform' => true, 'title' => $name,
                'used' => ['clients.sector_id' => 'clients', 'loans.sector_id' => 'loans'],
                'kept' => fn (Sector $sector) => DB::table('bot_msp2_entries')->where('reference_type', 'sector')->where('reference_id', $sector->id)->exists() ? "{$sector->name} is in returns sent to the Bank of Tanzania, so it is kept." : null,
                'fields' => fn (Sector $sector) => [
                    'name' => ['label' => 'Name', 'rules' => ['required', 'string', 'max:100', Rule::unique('sectors')->ignore($sector->id)]],
                    'code' => ['label' => 'Code', 'rules' => ['nullable', 'string', 'max:20']],
                ],
                'back' => fn () => route('saas.lists'),
            ],
            'collateral-type' => [
                'model' => CollateralType::class, 'name' => 'collateral type', 'ability' => 'platform.manage', 'platform' => true, 'title' => $name,
                'used' => ['collaterals.collateral_type_id' => 'collateral on the register'], 'instead' => 'Edit it and switch it off.',
                'fields' => fn (CollateralType $type) => [
                    'name' => ['label' => 'Name', 'rules' => ['required', 'string', 'max:100', Rule::unique('collateral_types')->ignore($type->id)]],
                    'code' => ['label' => 'Code', 'rules' => ['required', 'string', 'max:20', Rule::unique('collateral_types')->ignore($type->id)]],
                    'description' => ['label' => 'Description', 'rules' => ['nullable', 'string', 'max:255']],
                    'is_active' => ['label' => 'Can be chosen for new loans', 'type' => 'checkbox', 'rules' => ['boolean'], 'value' => $type->exists ? null : true],
                ],
                'back' => fn () => route('saas.lists'),
            ],
        ];
    }

    /**
     * @param  list<string>  $values
     * @param  string|null  $current  Kept as a choice even when the list no longer has it.
     * @return array<string, string>
     */
    private static function options(array $values, ?string $current = null): array
    {
        return collect($values)->push($current)->filter()->unique()->mapWithKeys(fn (string $value) => [$value => str_replace('_', ' ', $value)])->all();
    }

    private static function salaryApproved(PayrollExtra $extra): ?string
    {
        return app(Payroll::class)->isClosed($extra->employee_id, $extra->payroll_month) ? 'The salary of that month is already approved.' : null;
    }

    private static function untouched(RecurringDeposit $deposit): bool
    {
        return $deposit->status === 'Active' && (int) $deposit->paid_installments === 0 && (float) $deposit->balance === 0.0;
    }

    /** What a colleague wrote about a borrower is changed only by them or by a director. */
    private static function othersFollowUp(FollowUp $followUp): ?string
    {
        return match (true) {
            ! in_array($followUp->loan?->status, ['Disbursed', 'Active'], true) => 'This loan is closed, so its follow-ups stay as they were.',
            $followUp->collection_officer_id !== Auth::id() && ! Auth::user()?->isAdministrator() => 'Only the person who wrote it, or a director, may change it.',
            default => null,
        };
    }
}
