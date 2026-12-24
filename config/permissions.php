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

    'loans.apply' => ['director', 'loan_officer'],
    // A loan officer may not decide an application they prepared (see AppServiceProvider).
    'loans.approve' => ['director', 'loan_officer'],
    'loans.disburse' => ['director', 'cashier'],
    'loans.repay' => ['director', 'cashier'],
    'loans.reverse' => ['director', 'accountant'],
    'loans.restructure' => ['director'],
    'loans.writeoff' => ['director'],
    'loans.products' => ['director'],

    'savings.view' => ['director', 'loan_officer', 'cashier'],
    'savings.transact' => ['director', 'cashier'],
    'savings.products' => ['director'],
    'savings.interest' => ['director', 'accountant'],

    'loans.follow_up' => ['director', 'loan_officer'],

    'insurance.manage' => ['director', 'accountant'],
    'insurance.view' => ['director', 'loan_officer', 'accountant'],

    'reports.branches' => ['director', 'accountant'],

    'accounting.manage' => ['director', 'accountant'],
    'payroll.manage' => ['director', 'accountant'],
    'compliance.manage' => ['director', 'accountant'],
    'credit.manage' => ['director', 'loan_officer'],
    'vicoba.manage' => ['director'],

    'users.manage' => ['director'],
    'branches.manage' => ['director'],
    'settings.manage' => ['director'],
    'billing.manage' => ['director'],
    'apps.manage' => ['director'],
    'audit.view' => ['director'],

    'platform.manage' => [],
];
