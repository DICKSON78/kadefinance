<?php

/*
|--------------------------------------------------------------------------
| Role permissions
|--------------------------------------------------------------------------
| Ability => role codes allowed to perform it. Every ability is registered
| as a Gate in AppServiceProvider and enforced with the `can:` middleware.
| The platform owner (super admin) passes every ability; an empty list
| therefore means "platform owner only".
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
    'originators.pay' => ['director', 'accountant'],
    'securities.manage' => ['director', 'accountant'],

    'savings.view' => ['director', 'loan_officer', 'cashier'],
    'savings.transact' => ['director', 'cashier'],
    'savings.reverse' => ['director', 'accountant'],
    'savings.hold' => ['director'],
    'savings.overdraft' => ['director'],
    'savings.waive' => ['director'],
    'savings.products' => ['director'],
    'shares.setup' => ['director'],
    'savings.interest' => ['director', 'accountant'],

    'loans.follow_up' => ['director', 'loan_officer'],

    'insurance.manage' => ['director', 'accountant'],
    'insurance.view' => ['director', 'loan_officer', 'accountant'],

    'reports.build' => ['director', 'accountant'],
    'crm.use' => ['director', 'loan_officer'],
    // Everybody's tasks and leads, the stages and the targets.
    'crm.manage' => ['director'],
    'messages.manage' => ['director'],
    'letters.write' => ['director', 'loan_officer', 'accountant'],
    // Their signature makes a letter official.
    'letters.sign' => ['director'],
    'surveys.manage' => ['director'],
    'reports.cash_ahead' => ['director', 'accountant'],
    'reports.branches' => ['director', 'accountant'],

    'till.use' => ['director', 'cashier'],
    'till.review' => ['director', 'accountant'],
    'accounting.manage' => ['director', 'accountant'],
    'hr.manage' => ['director', 'accountant'],
    'payroll.manage' => ['director', 'accountant'],
    'compliance.manage' => ['director', 'accountant'],
    'credit.manage' => ['director', 'loan_officer'],
    'vicoba.manage' => ['director'],

    // An insurance company's own work.
    'ins.view' => ['director', 'underwriter', 'claims_officer', 'accountant', 'cashier'],
    'ins.underwrite' => ['director', 'underwriter'],
    'ins.approve' => ['director'],
    'ins.claims' => ['director', 'claims_officer'],
    'ins.claims_approve' => ['director'],
    'ins.cash' => ['director', 'cashier', 'accountant'],
    'ins.setup' => ['director'],
    'ins.books' => ['director', 'accountant'],

    // Agree to, or refuse, what a colleague did (config/approvals.php).
    'approvals.decide' => ['director', 'accountant'],

    'users.manage' => ['director'],
    'branches.manage' => ['director'],
    'settings.manage' => ['director'],
    'billing.manage' => ['director'],
    'apps.manage' => ['director'],
    'audit.view' => ['director'],

    'platform.manage' => [],
];
