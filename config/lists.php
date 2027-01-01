<?php

use App\Models as M;
use App\Models\Insurance as Ins;

/*
 * What each list can be searched and sorted by. App\Support\Lists reads it.
 *
 * search: columns, or columns of a record it belongs to ("loan.client.first_name").
 * sorts: words shown => column. "#" marks a number, "@" a day; text has no mark.
 */
$person = fn (string $path = ''): array => array_map(fn (string $name) => $path.$name, ['first_name', 'middle_name', 'last_name', 'phone', 'client_no']);
$staff = ['first_name', 'middle_name', 'last_name', 'emp_no', 'phone'];

return [
    // Clients
    M\Client::class => ['search' => [...$person(), 'phone2', 'id_number'], 'sorts' => ['Name' => 'first_name', 'Registered' => '@created_at', 'Number' => 'client_no']],
    M\Guarantor::class => ['search' => ['first_name', 'middle_name', 'last_name', 'phone', 'id_number'], 'sorts' => ['Name' => 'first_name', 'Registered' => '@created_at', 'Income' => '#monthly_income']],
    M\Group::class => ['search' => ['name', 'code'], 'sorts' => ['Name' => 'name', 'Code' => 'code', 'Started' => '@created_at']],
    M\Center::class => ['search' => ['name', 'code', 'address'], 'sorts' => ['Name' => 'name', 'Code' => 'code', 'Started' => '@created_at']],
    M\CenterMeeting::class => ['search' => ['notes', 'status'], 'sorts' => ['Day' => '@meeting_date', 'Status' => 'status']],
    M\ClientMove::class => ['search' => [...$person('client.'), 'reason'], 'sorts' => ['Client' => 'client.first_name', 'Answered' => '@decided_at', 'Answer' => 'status']],
    M\Letter::class => ['search' => ['letter_no', 'subject', 'to_name'], 'sorts' => ['Date' => '@written_on', 'Subject' => 'subject', 'Number' => 'letter_no', 'Status' => 'status']],
    M\SurveyReply::class => ['search' => $person('client.'), 'sorts' => ['Date' => '@taken_on', 'Score' => '#score', 'Client' => 'client.first_name']],
    M\Campaign::class => ['search' => ['name', 'message', 'subject'], 'sorts' => ['Name' => 'name', 'Written' => '@created_at', 'Status' => 'status']],
    M\OutgoingMessage::class => ['search' => [...$person('client.'), 'text'], 'sorts' => ['Written' => '@created_at', 'Client' => 'client.first_name', 'Status' => 'status']],
    M\Complaint::class => ['search' => ['number', 'complainant_name', 'contact', 'description', 'category'], 'sorts' => ['Received' => '@received_at', 'Answer by' => '@answer_by', 'Name' => 'complainant_name', 'Number' => 'number']],
    M\StrLog::class => ['search' => ['reference_no', 'complainant_name', 'reason', 'account_no', ...$person('client.')], 'sorts' => ['Date' => '@transaction_date', 'Amount' => '#amount', 'Number' => 'reference_no']],
    M\SupportRequest::class => ['search' => ['number', 'subject', 'institution.name'], 'sorts' => ['Last word' => '@updated_at', 'Asked' => '@created_at', 'Number' => 'number']],
    M\CrmTask::class => ['search' => ['title', 'note', ...$person('client.'), 'lead.first_name', 'lead.last_name'], 'sorts' => ['Day' => '@due_on', 'Title' => 'title', 'Kind' => 'kind']],
    M\Lead::class => ['search' => ['first_name', 'last_name', 'phone', 'email'], 'sorts' => ['Name' => 'first_name', 'Amount' => '#amount', 'Follow up' => '@follow_up_on', 'Added' => '@created_at']],

    // Loans
    M\Vendor::class => ['search' => ['name', 'phone', 'tin', 'sells'], 'sorts' => ['Name' => 'name']],
    M\Loan::class => ['search' => ['loan_no', ...$person('client.')], 'sorts' => ['Client' => 'client.first_name', 'Amount' => '#applied_amount', 'Applied' => '@application_date', 'Paid out' => '@disbursement_date', 'Days late' => '#days_overdue', 'Loan number' => 'loan_no']],
    M\LoanRepayment::class => ['search' => ['payment_no', 'reference', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Date' => '@payment_date', 'Amount' => '#amount', 'Client' => 'loan.client.first_name', 'Loan number' => 'loan.loan_no']],
    M\LoanProduct::class => ['search' => ['name', 'code'], 'sorts' => ['Name' => 'name', 'Interest' => '#interest_rate', 'Biggest loan' => '#max_amount']],
    M\LoanPause::class => ['search' => ['reason', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Starts' => '@starts_on', 'Client' => 'loan.client.first_name', 'Loan number' => 'loan.loan_no']],
    M\LoanCheque::class => ['search' => ['cheque_no', 'bank', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Date on it' => '@dated', 'Amount' => '#amount', 'Bank' => 'bank', 'Client' => 'loan.client.first_name']],
    M\LoanClassChange::class => ['search' => ['to_class', 'from_class', 'reason', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Date' => '@changed_on', 'Days late' => '#days_late', 'Principal owed' => '#principal', 'Client' => 'loan.client.first_name']],
    M\LoanProvision::class => ['search' => ['loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Date' => '@provision_date', 'Provision' => '#provision_amount', 'Principal left' => '#outstanding_principal', 'Client' => 'loan.client.first_name']],
    M\Collateral::class => ['search' => ['description', 'document_ref', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Value' => '#value', 'Valued on' => '@valuation_date', 'Description' => 'description', 'Loan number' => 'loan.loan_no']],
    M\ClientRefund::class => ['search' => ['reference', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Date' => '@paid_on', 'Amount' => '#amount', 'Client' => 'loan.client.first_name']],
    M\CreditLine::class => ['search' => ['line_no', ...$person('client.')], 'sorts' => ['Client' => 'client.first_name', 'Limit' => '#limit_amount', 'Ends' => '@ends_on', 'Status' => 'status']],
    M\PaymentFile::class => ['search' => ['name'], 'sorts' => ['Recorded' => '@created_at', 'Name' => 'name', 'Payments' => '#payments', 'Total' => '#total']],
    M\SecurityPrice::class => ['search' => ['price', 'priced_on'], 'sorts' => ['Day' => '@priced_on', 'Price' => '#price']],
    M\InsuranceClaim::class => ['search' => ['claim_no', 'event', 'loan.loan_no', ...$person('loan.client.')], 'sorts' => ['Happened' => '@event_date', 'Claimed' => '#amount_claimed', 'Client' => 'loan.client.first_name', 'Status' => 'status']],

    // Savings and shares
    M\SavingsAccount::class => ['search' => ['account_no', ...$person('client.')], 'sorts' => ['Client' => 'client.first_name', 'Balance' => '#balance', 'Opened' => '@opened_at', 'Account number' => 'account_no']],
    M\SavingsProduct::class => ['search' => ['name', 'code'], 'sorts' => ['Name' => 'name', 'Interest' => '#interest_rate', 'Type' => 'type']],
    M\FixedDeposit::class => ['search' => ['deposit_no', ...$person('client.')], 'sorts' => ['Client' => 'client.first_name', 'Amount' => '#principal_amount', 'Started' => '@start_date', 'Ends' => '@maturity_date']],
    M\RecurringDeposit::class => ['search' => ['deposit_no', ...$person('client.')], 'sorts' => ['Client' => 'client.first_name', 'Balance' => '#balance', 'Started' => '@start_date', 'Ends' => '@maturity_date']],
    M\StandingOrder::class => ['search' => ['account.account_no', ...$person('account.client.'), 'loan.loan_no'], 'sorts' => ['Next' => '@next_on', 'Amount' => '#amount', 'Client' => 'account.client.first_name']],
    M\InterestPosting::class => ['search' => ['product.name', 'status'], 'sorts' => ['Date' => '@posting_date', 'Interest' => '#total_interest', 'Accounts' => '#total_accounts', 'Product' => 'product.name']],
    M\ShareAccount::class => ['search' => ['account_no', ...$person('client.')], 'sorts' => ['Member' => 'client.first_name', 'Shares' => '#shares', 'Paid in' => '#paid_in', 'Opened' => '@created_at']],
    M\Dividend::class => ['search' => ['product.name', 'status'], 'sorts' => ['Until' => '@ends_on', 'Amount' => '#amount', 'Shares of' => 'product.name']],
    M\DividendLine::class => ['search' => ['account.account_no', ...$person('account.client.')], 'sorts' => ['Dividend' => '#amount', 'Member' => 'account.client.first_name', 'Tax' => '#tax', 'Paid on' => '@paid_on']],

    // Accounts and cash
    M\JournalEntry::class => ['search' => ['journal_no', 'description'], 'sorts' => ['Date' => '@entry_date', 'Number' => 'journal_no', 'Status' => 'status']],
    M\Expense::class => ['search' => ['description', 'payee', 'reference_no', 'account.name'], 'sorts' => ['Date' => '@expense_date', 'Amount' => '#amount', 'Paid to' => 'payee']],
    M\SupplierBill::class => ['search' => ['supplier', 'bill_no', 'description'], 'sorts' => ['Supplier' => 'supplier', 'Due' => '@due_date', 'Bill date' => '@bill_date', 'Amount' => '#amount']],
    M\FixedAsset::class => ['search' => ['name', 'asset_no', 'serial_no', 'location'], 'sorts' => ['Name' => 'name', 'Cost' => '#cost', 'Bought' => '@purchased_on', 'Kind' => 'category']],
    M\BranchTransfer::class => ['search' => ['transfer_no', 'note', 'fromBranch.name', 'toBranch.name'], 'sorts' => ['Sent' => '@sent_on', 'Amount' => '#amount', 'From' => 'fromBranch.name', 'To' => 'toBranch.name']],
    M\TillSession::class => ['search' => ['user.name', 'branch.name', 'note'], 'sorts' => ['Closed' => '@closed_at', 'Cashier' => 'user.name', 'Counted' => '#counted_amount', 'Difference' => '#difference']],
    M\LoanFundTransaction::class => ['search' => ['description', 'type'], 'sorts' => ['Date' => '@transaction_date', 'Amount' => '#amount', 'Type' => 'type']],

    M\OnlineMeeting::class => ['search' => ['title', 'number', 'agenda', 'minutes', 'place', 'group.name', 'host.name', 'status'], 'sorts' => ['When' => '@starts_at', 'Title' => 'title']],
    M\OfficeFile::class => ['search' => ['title', 'number', 'party', 'their_ref', 'notes', 'kept_at', 'cabinet.name', 'folder.name', 'documents.name', ...array_map(fn (string $name) => "employee.{$name}", $staff)], 'sorts' => ['Name' => 'title', 'Put in' => '@created_at', 'Ends' => '@ends_on', 'With' => 'party', 'Amount' => '#amount']],
    M\OfficePaper::class => ['search' => ['number', 'title', 'author.name', 'fromDepartment.name', 'toDepartment.name'], 'sorts' => ['Changed' => '@updated_at', 'Name' => 'title', 'Number' => 'number', 'Status' => 'status', 'Words' => '#words']],
    M\OfficeFileLoan::class => ['search' => ['name', 'reason', 'file.title', 'file.number'], 'sorts' => ['Taken' => '@taken_at', 'Back by' => '@back_by', 'Who' => 'name']],
    M\Document::class => ['search' => ['name', 'type'], 'sorts' => ['Added' => '@created_at', 'Name' => 'name', 'What it is' => 'type']],
    M\OnlineMeetingTask::class => ['search' => ['what', 'user.name', 'meeting.title'], 'sorts' => ['By' => '@due_on', 'Who' => 'user.name']],

    // VICOBA
    M\VicobaMember::class => ['search' => ['member_no', 'role', ...$person('client.')], 'sorts' => ['Name' => 'client.first_name', 'Shares' => '#share_capital', 'Joined' => '@joined_at', 'Number' => 'member_no']],
    M\VicobaMeeting::class => ['search' => ['group.name', 'place', 'status'], 'sorts' => ['Day' => '@meeting_date', 'Group' => 'group.name', 'Money in' => '#cash_in', 'Money out' => '#cash_out']],
    M\VicobaLoan::class => ['search' => ['loan_no', 'group.name', ...$person('member.client.')], 'sorts' => ['Member' => 'member.client.first_name', 'Amount' => '#principal', 'Closed' => '@closed_at', 'Given' => '@disbursed_at']],
    M\VicobaFine::class => ['search' => ['reason', 'note', 'group.name', ...$person('member.client.')], 'sorts' => ['Day' => '@fined_on', 'Member' => 'member.client.first_name', 'Fine' => '#amount']],
    M\VicobaFundLedger::class => ['search' => ['note', 'category', 'group.name', ...$person('member.client.')], 'sorts' => ['Date' => '@happened_on', 'Amount' => '#amount', 'What' => 'category']],
    M\VicobaTransfer::class => ['search' => ['reference', 'note', 'group.name'], 'sorts' => ['Date' => '@moved_on', 'Amount' => '#amount', 'Group' => 'group.name']],
    M\VicobaShareOut::class => ['search' => ['share_out_no', 'group.name'], 'sorts' => ['Day' => '@shared_on', 'Paid' => '#paid', 'Profit' => '#profit', 'Group' => 'group.name']],

    // Staff
    M\PayrollEmployee::class => ['search' => [...$staff, 'designation', 'department'], 'sorts' => ['Name' => 'first_name', 'Joined' => '@joining_date', 'Department' => 'department', 'Post' => 'designation']],
    M\PayrollLeave::class => ['search' => [...array_map(fn (string $name) => "employee.{$name}", $staff), 'reason', 'leave_type'], 'sorts' => ['Starts' => '@leave_from', 'Name' => 'employee.first_name', 'Days' => '#total_days', 'Kind' => 'leave_type']],
    M\StaffClaim::class => ['search' => [...array_map(fn (string $name) => "employee.{$name}", $staff), 'description'], 'sorts' => ['Spent on' => '@spent_on', 'Name' => 'employee.first_name', 'Amount' => '#amount', 'Status' => 'status']],
    M\StaffAdvance::class => ['search' => [...array_map(fn (string $name) => "employee.{$name}", $staff), 'reason'], 'sorts' => ['Asked' => '@created_at', 'Name' => 'employee.first_name', 'Amount' => '#amount', 'Status' => 'status']],

    // Insurance company
    Ins\Customer::class => ['search' => ['name', 'customer_no', 'phone', 'id_no', 'email'], 'sorts' => ['Name' => 'name', 'Registered' => '@created_at', 'Number' => 'customer_no']],
    Ins\Policy::class => ['sorts' => ['Customer' => 'customer.name', 'Sum insured' => '#sum_insured', 'Premium' => '#premium', 'Starts' => '@starts_on', 'Ends' => '@ends_on']],
    Ins\Claim::class => ['sorts' => ['Reported' => '@notified_on', 'Lost on' => '@loss_on', 'Customer' => 'policy.customer.name', 'Estimate' => '#estimate', 'Status' => 'status']],
    Ins\Receipt::class => ['search' => ['receipt_no', 'reference', 'policy.policy_no', 'policy.customer.name'], 'sorts' => ['Date' => '@received_on', 'Amount' => '#amount', 'Customer' => 'policy.customer.name']],
    Ins\LossReport::class => ['search' => ['cause', 'policy.policy_no', 'policy.customer.name'], 'sorts' => ['Date' => '@created_at', 'Amount' => '#estimate']],
    Ins\Settlement::class => ['search' => ['settlement_no', 'reference', 'intermediary.name', 'reinsurer.name'], 'sorts' => ['Date' => '@settled_on', 'Amount' => '#amount']],
    Ins\Transaction::class => ['search' => ['note_no', 'type', 'policy.policy_no', 'policy.customer.name'], 'sorts' => ['Date' => '@booked_on', 'Premium' => '#premium', 'Total' => '#total', 'Customer' => 'policy.customer.name']],
    Ins\Closing::class => ['search' => ['closed_to'], 'sorts' => ['Closed to' => '@closed_to', 'Unearned' => '#unearned']],

    // Management
    M\Institution::class => ['search' => ['name', 'code', 'email', 'phone'], 'sorts' => ['Name' => 'name', 'Joined' => '@created_at']],
    M\BillingInvoice::class => ['search' => ['invoice_no', 'institution.name'], 'sorts' => ['Issued' => '@issued_at', 'Due' => '@due_date', 'Amount' => '#amount']],
    M\User::class => ['search' => ['name', 'username', 'email', 'phone'], 'sorts' => ['Name' => 'name', 'Last seen' => '@last_login_at', 'Added' => '@created_at']],
    M\Holiday::class => ['search' => ['name', 'branch.name'], 'sorts' => ['Day' => '@starts_on', 'Name' => 'name']],
    M\ApprovalRequest::class => ['search' => ['subject', 'note', 'maker.name', 'decider.name'], 'sorts' => ['Decided' => '@decided_at', 'Amount' => '#amount', 'Asked by' => 'maker.name', 'Status' => 'status']],
    M\AuditFinding::class => ['search' => ['finding_no', 'title', 'detail', 'answer'], 'sorts' => ['Written' => '@created_at', 'Amount' => '#amount']],
    M\AuditLog::class => ['sorts' => ['Time' => '@created_at', 'User' => 'username', 'Action' => 'action']],
    M\SystemLog::class => ['search' => ['username', 'activity', 'path', 'ip_address'], 'sorts' => ['Time' => '@created_at', 'User' => 'username', 'Status' => '#status']],
    M\NotificationLog::class => ['sorts' => ['Time' => '@created_at', 'Sent to' => 'recipient', 'Status' => 'status']],
    M\WebhookDelivery::class => ['search' => ['event', 'status', 'problem', 'endpoint.url'], 'sorts' => ['Time' => '@created_at', 'Event' => 'event', 'Tries' => '#attempts']],
    M\ClickpesaTransaction::class => ['sorts' => ['Time' => '@created_at', 'Amount' => '#amount', 'Status' => 'status']],
];
