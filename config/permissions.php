<?php

/*
|--------------------------------------------------------------------------
| Role permissions
|--------------------------------------------------------------------------
| Ability => role codes allowed to perform it. Every ability is registered
| as a Gate in AppServiceProvider and enforced with the `can:` middleware.
| The platform owner (super admin) passes every ability; an empty list
| therefore means "platform owner only". An auditor is given abilities to look:
| App\Http\Middleware\AuditorsOnlyLook refuses everything they would change.
*/

return [
    'clients.manage' => ['director', 'loan_officer'],

    // Ask to take a client to another branch. That branch, or a director, says yes.
    'clients.move' => ['director', 'loan_officer'],
    'loans.reassign' => ['director'],
    'loans.dunning' => ['director'],

    'loans.apply' => ['director', 'loan_officer'],
    // A loan officer may not decide an application they prepared (see AppServiceProvider).
    'loans.approve' => ['director', 'loan_officer'],
    'loans.disburse' => ['director', 'cashier'],
    'loans.repay' => ['director', 'cashier'],
    'loans.reverse' => ['director', 'accountant'],
    'loans.restructure' => ['director'],
    'loans.writeoff' => ['director'],
    'loans.sell' => ['director'],
    'loans.products' => ['director'],
    'decisions.manage' => ['director'],
    'originators.manage' => ['director'],
    'vendors.manage' => ['director', 'accountant'],
    'originators.pay' => ['director', 'accountant'],
    'securities.manage' => ['director', 'accountant'],

    'savings.view' => ['director', 'loan_officer', 'cashier', 'auditor'],
    'savings.transact' => ['director', 'cashier'],
    'savings.reverse' => ['director', 'accountant'],
    'savings.hold' => ['director'],
    'savings.overdraft' => ['director'],
    'savings.waive' => ['director'],
    'savings.products' => ['director'],
    'shares.setup' => ['director'],
    'savings.interest' => ['director', 'accountant'],

    'loans.follow_up' => ['director', 'loan_officer', 'auditor'],

    'insurance.manage' => ['director', 'accountant'],
    'insurance.view' => ['director', 'loan_officer', 'accountant', 'auditor'],

    'reports.build' => ['director', 'accountant'],
    'crm.use' => ['director', 'loan_officer'],
    // Everybody's tasks and leads, the stages and the targets.
    'crm.manage' => ['director'],
    'messages.manage' => ['director'],
    'letters.write' => ['director', 'loan_officer', 'accountant'],
    // Their signature makes a letter official.
    'letters.sign' => ['director'],
    'surveys.manage' => ['director'],
    'reports.cash_ahead' => ['director', 'accountant', 'auditor'],
    'reports.branches' => ['director', 'accountant', 'auditor'],

    'till.use' => ['director', 'cashier'],
    'till.review' => ['director', 'accountant', 'auditor'],
    'accounting.manage' => ['director', 'accountant', 'auditor'],
    // Every colleague can hold a meeting and be asked to one; the account of the video is for a director.
    'meetings.use' => ['director', 'loan_officer', 'cashier', 'accountant', 'auditor', 'underwriter', 'claims_officer'],
    // Records of meetings they were not at. A meeting that runs stays closed to them like to everybody else.
    'meetings.records' => ['director', 'auditor'],
    // Corrects the minutes of any meeting that was held, and deletes a record. What was there stays in the audit trail.
    'meetings.correct' => ['director'],
    // Each cabinet says itself which roles open it.
    'files.use' => ['director', 'loan_officer', 'cashier', 'accountant', 'auditor', 'underwriter', 'claims_officer'],
    'files.manage' => ['director'],
    'hr.manage' => ['director', 'accountant', 'auditor'],
    'payroll.manage' => ['director', 'accountant', 'auditor'],
    'compliance.manage' => ['director', 'accountant', 'auditor'],
    'credit.manage' => ['director', 'loan_officer', 'auditor'],
    // Whoever writes what happened at a meeting does not also decide about loans, rules and money that goes out.
    'vicoba.manage' => ['director', 'loan_officer', 'auditor'],
    'vicoba.decide' => ['director'],

    // An insurance company's own work.
    'ins.view' => ['director', 'underwriter', 'claims_officer', 'accountant', 'cashier', 'auditor'],
    'ins.underwrite' => ['director', 'underwriter'],
    'ins.approve' => ['director'],
    'ins.claims' => ['director', 'claims_officer'],
    'ins.claims_approve' => ['director'],
    'ins.cash' => ['director', 'cashier', 'accountant'],
    'ins.setup' => ['director'],
    'ins.books' => ['director', 'accountant', 'auditor'],

    // Agree to, or refuse, what a colleague did (config/approvals.php).
    'approvals.decide' => ['director', 'accountant'],

    'users.manage' => ['director'],
    'branches.manage' => ['director'],
    'settings.manage' => ['director'],
    'billing.manage' => ['director'],
    'apps.manage' => ['director'],
    'audit.view' => ['director', 'auditor'],

    'platform.manage' => [],
];
