<?php

/*
|--------------------------------------------------------------------------
| What each ability is called
|--------------------------------------------------------------------------
| Group => ability of config/permissions.php => name, for the page where an
| institution makes its own roles. `for` keeps a group to lenders or insurers.
| An ability that is not listed here cannot be given to an own role.
*/

return [
    'Clients' => ['for' => 'lenders', 'clients.manage' => 'Register clients, groups, guarantors and leads', 'clients.move' => 'Ask to move a client to another branch', 'credit.manage' => 'Assess credit and keep bureau reports'],
    'CRM' => ['for' => 'lenders', 'crm.use' => 'Own tasks, leads board and the story of clients', 'crm.manage' => 'Tasks and leads of everybody, stages and targets', 'messages.manage' => 'Campaigns, mailings and templates of letters', 'letters.write' => 'Write letters', 'letters.sign' => 'Sign letters with a signature and the stamp', 'surveys.manage' => 'Surveys'],
    'Loans' => ['for' => 'lenders', 'loans.apply' => 'Prepare applications', 'loans.approve' => 'Approve and reject applications', 'loans.disburse' => 'Pay loans out', 'loans.repay' => 'Receive payments', 'loans.follow_up' => 'Follow up late loans', 'loans.reverse' => 'Reverse payments and payouts', 'loans.restructure' => 'Restructure, pause and freeze', 'loans.writeoff' => 'Write off, waive and sell collateral', 'loans.sell' => 'Sell loans to investors and buy them back', 'loans.reassign' => 'Give loans to another officer', 'loans.dunning' => 'Set up reminders'],
    'Loan setup' => ['for' => 'lenders', 'loans.products' => 'Loan products, categories and base rates', 'decisions.manage' => 'Decision rules, score and credit bureau', 'securities.manage' => 'Prices of shares and bonds', 'originators.manage' => 'Who brings loans', 'vendors.manage' => 'Sellers of goods and where they are paid', 'originators.pay' => 'Pay commission to who brings loans'],
    'Savings' => ['for' => 'lenders', 'savings.view' => 'See savings', 'savings.transact' => 'Take deposits and pay withdrawals', 'savings.reverse' => 'Reverse movements', 'savings.hold' => 'Hold savings', 'savings.overdraft' => 'Allow overdrafts', 'savings.waive' => 'Waive savings charges', 'savings.products' => 'Savings products', 'savings.interest' => 'Post interest and its tax', 'shares.setup' => 'Kinds of shares and dividends'],
    'Loan insurance' => ['for' => 'lenders', 'insurance.view' => 'See loan insurance', 'insurance.manage' => 'Insurers, premiums and claims'],
    'Groups' => ['for' => 'lenders', 'vicoba.manage' => 'Write meetings, members and payments of VICOBA groups', 'vicoba.decide' => 'Decide loans, rules and money out of VICOBA groups'],
    'Insurance company' => ['for' => 'insurers', 'ins.view' => 'See policies and claims', 'ins.underwrite' => 'Quotations and policies', 'ins.approve' => 'Approve policies', 'ins.claims' => 'Handle claims', 'ins.claims_approve' => 'Approve claims', 'ins.cash' => 'Receive premiums and pay claims', 'ins.setup' => 'Products, agents and reinsurance', 'ins.books' => 'Settlements and books of the company'],
    'Money and books' => ['till.use' => 'Have a till', 'till.review' => 'Look at all tills', 'accounting.manage' => 'Accounts, journals and statements', 'compliance.manage' => 'Returns and complaints', 'reports.cash_ahead' => 'Cash ahead', 'reports.branches' => 'Compare branches', 'reports.build' => 'Build own reports'],
    'Office' => ['meetings.use' => 'Online meetings of the staff', 'meetings.records' => 'Read the records of all meetings', 'meetings.correct' => 'Correct and delete the records of all meetings', 'files.use' => 'Open the cabinets, write papers and send requests', 'files.manage' => 'Look after cabinets, departments, secret files and the bin', 'hr.manage' => 'Staff records', 'payroll.manage' => 'Payroll', 'approvals.decide' => 'Agree to what a colleague did'],
    'Administration' => ['users.manage' => 'Users and roles', 'branches.manage' => 'Branches', 'settings.manage' => 'Settings and own fields', 'apps.manage' => 'Choose apps', 'billing.manage' => 'The FedhaDesk plan', 'audit.view' => 'Audit desk, findings and who did what'],
];
