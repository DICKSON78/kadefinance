<?php

/*
|--------------------------------------------------------------------------
| KADEFinance App Registry — "Odoo ya Microfinance"
|--------------------------------------------------------------------------
| Every installable mini-app is declared here. Each app ships its own
| menu (rendered dynamically in the UI shell), is gated by the
| `EnsureAppInstalled` middleware and can be installed/uninstalled
| per tenant from the App Store.
*/

return [

    'accounting' => [
        'name'      => 'Accounting',
        'icon'      => 'fa-book',
        'color'     => '#800020',
        'tagline'   => 'Akaunting-style: double-entry ledgers, statements & bank reconciliation.',
        'group'     => 'Accounting',
        'install'   => 'side',
        'feature'   => 'accounting',
        'menu-order' => 20,
        'menu'      => [
            ['route' => 'accounting.coa',             'label' => 'Chart of Accounts',  'icon' => 'fa-list'],
            ['route' => 'accounting.journals',        'label' => 'Journal',            'icon' => 'fa-journal-whills'],
            ['route' => 'accounting.ledger',          'label' => 'General Ledger',     'icon' => 'fa-book-open'],
            ['route' => 'accounting.trial_balance',   'label' => 'Trial Balance',      'icon' => 'fa-balance-scale'],
            ['route' => 'accounting.income_statement','label' => 'P&L Statement',      'icon' => 'fa-chart-line'],
            ['route' => 'accounting.balance_sheet',   'label' => 'Balance Sheet',      'icon' => 'fa-file-invoice-dollar'],
            ['route' => 'accounting.cash_flow',       'label' => 'Cash Flow',          'icon' => 'fa-money-bill-wave'],
            ['route' => 'accounting.reconciliation.index', 'label' => 'Bank Reconciliation','icon' => 'fa-handshake'],
            ['route' => 'accounting.loan_fund',       'label' => 'Loan Fund',          'icon' => 'fa-coins'],
            ['route' => 'accounting.provisions',      'label' => 'Provisions',         'icon' => 'fa-shield-alt'],
            ['route' => 'accounting.charges',         'label' => 'Charges',            'icon' => 'fa-receipt'],
            ['route' => 'accounting.periods',         'label' => 'Periods',            'icon' => 'fa-calendar-alt'],
        ],
    ],

    'vicoba' => [
        'name'      => 'VICOBA',
        'icon'      => 'fa-people-roof',
        'color'     => '#0f766e',
        'tagline'   => 'Weekly savings groups: cycles, shares, internal loans, social fund, fines & share-out.',
        'group'     => 'VICOBA',
        'install'   => 'side',
        'feature'   => 'vicoba',
        'menu-order' => 40,
        'menu'      => [
            ['route' => 'vicoba.index',         'label' => 'VICOBA Groups',        'icon' => 'fa-people-roof'],
            ['route' => 'vicoba.show',          'label' => 'Group Dashboard',      'icon' => 'fa-house'],
            ['route' => 'vicoba.meeting.create','label' => 'Meeting Ledger',       'icon' => 'fa-calendar-week'],
            ['route' => 'vicoba.fund',          'label' => 'Fund Ledger',          'icon' => 'fa-scale-balanced'],
            ['route' => 'vicoba.social.out',    'label' => 'Social Fund Payout',   'icon' => 'fa-hand-holding-medical'],
            ['route' => 'vicoba.fund.adjust',   'label' => 'Fund Adjustments',     'icon' => 'fa-pen'],
            ['route' => 'vicoba.shareout',      'label' => 'Share-Out / Cycle',    'icon' => 'fa-hand-holding-heart'],
            ['route' => 'vicoba.reports',       'label' => 'Cycle Report & PDF',   'icon' => 'fa-chart-bar'],
            ['route' => 'vicoba.passbook',      'label' => 'Member Passbook',      'icon' => 'fa-book-open'],
            ['route' => 'vicoba.certificate',   'label' => 'Share Certificate',    'icon' => 'fa-award'],
            ['route' => 'vicoba.edit',          'label' => 'Group Settings',       'icon' => 'fa-gear'],
        ],
    ],

    'payroll' => [
        'name'      => 'Payroll',
        'icon'      => 'fa-money-check-alt',
        'color'     => '#6d28d9',
        'tagline'   => 'Staff salaries, NSSF/SDL/WCF & PAYE compliance, payslips.',
        'group'     => 'Payroll',
        'install'   => 'side',
        'feature'   => 'payroll',
        'menu-order' => 50,
        'menu'      => [
            ['route' => 'payroll.index',    'label' => 'Payroll',    'icon' => 'fa-money-check-alt'],
            ['route' => 'payroll.employees','label' => 'Employees',  'icon' => 'fa-users'],
            ['route' => 'payroll.payheads', 'label' => 'Payheads',   'icon' => 'fa-coins'],
            ['route' => 'payroll.leaves',   'label' => 'Leaves',     'icon' => 'fa-calendar-minus'],
        ],
    ],

    'compliance' => [
        'name'      => 'Compliance',
        'icon'      => 'fa-gavel',
        'color'     => '#166534',
        'tagline'   => 'BOT returns & reporting, AML CTR/STR, complaints & borrower categories.',
        'group'     => 'Compliance',
        'install'   => 'side',
        'feature'   => 'compliance',
        'menu-order' => 60,
        'menu'      => [
            ['route' => 'compliance.index',         'label' => 'Compliance Centre', 'icon' => 'fa-house-shield'],
            ['route' => 'compliance.bot.index',     'label' => 'MSP2 Returns',      'icon' => 'fa-file-invoice-dollar'],
            ['route' => 'compliance.classification','label' => 'Classification',    'icon' => 'fa-layer-group'],
            ['route' => 'compliance.statistical',   'label' => 'Statistical Return','icon' => 'fa-chart-column'],
            ['route' => 'compliance.ctr',           'label' => 'Large Cash (CTR)',  'icon' => 'fa-sack-dollar'],
            ['route' => 'compliance.str',           'label' => 'Suspicious (STR)',  'icon' => 'fa-eye'],
            ['route' => 'compliance.dormant',       'label' => 'Dormant Accounts',  'icon' => 'fa-moon'],
            ['route' => 'compliance.rates',         'label' => 'Lending Rates',     'icon' => 'fa-percent'],
            ['route' => 'compliance.complaints',    'label' => 'Complaints',        'icon' => 'fa-comments'],
        ],
    ],

    'credit' => [
        'name'      => 'Credit Profile',
        'icon'      => 'fa-brain',
        'color'     => '#b45309',
        'tagline'   => 'AI decision-support scorecard & early-warning watchlist.',
        'group'     => 'Credit',
        'install'   => 'side',
        'feature'   => 'ai_credit_score',
        'menu-order' => 70,
        'menu'      => [
            ['route' => 'credit.index',   'label' => 'AI Assessment', 'icon' => 'fa-brain'],
            ['route' => 'credit.monitor', 'label' => 'Watchlist',     'icon' => 'fa-bell'],
        ],
    ],

    'mfi' => [
        'name'      => 'MFI Core',
        'icon'      => 'fa-hand-holding-usd',
        'color'     => '#1d4ed8',
        'tagline'   => 'Borrowers, groups & guarantors plus individual loans, savings & deposits (core banking).',
        'group'     => 'MFI',
        'install'   => 'core',     // core app — always installed
        'feature'   => null,
        'menu-order' => 5,
        'menu'      => [
            ['route' => 'clients.index',         'label' => 'Borrowers',         'icon' => 'fa-users'],
            ['route' => 'clients.groups',        'label' => 'Teams',              'icon' => 'fa-layer-group'],
            ['route' => 'clients.guarantors',    'label' => 'Guarantors',         'icon' => 'fa-handshake'],
            ['route' => 'centers.index',         'label' => 'Centers & Meetings', 'icon' => 'fa-location-dot'],
            ['route' => 'loans.index',           'label' => 'Loans',              'icon' => 'fa-hand-holding-usd'],
            ['route' => 'loans.applications',    'label' => 'Applications',       'icon' => 'fa-inbox'],
            ['route' => 'loans.pending',         'label' => 'Pending',            'icon' => 'fa-clock'],
            ['route' => 'loans.active',          'label' => 'Active',             'icon' => 'fa-circle-check'],
            ['route' => 'loans.disbursements',   'label' => 'Disbursements',      'icon' => 'fa-circle-dollar-to-slot'],
            ['route' => 'loans.repayments',      'label' => 'Repayments',         'icon' => 'fa-arrow-up-from-bracket'],
            ['route' => 'loans.completed',       'label' => 'Completed',          'icon' => 'fa-check-double'],
            ['route' => 'loans.products',        'label' => 'Loan Products',      'icon' => 'fa-tags'],
            ['route' => 'loans.calculator',      'label' => 'Calculator',         'icon' => 'fa-calculator'],
            ['route' => 'savings.index',         'label' => 'Savings Accounts',   'icon' => 'fa-piggy-bank'],
            ['route' => 'savings.products',      'label' => 'Savings Products',   'icon' => 'fa-box-open'],
            ['route' => 'savings.fixed_deposits',    'label' => 'Fixed Deposits', 'icon' => 'fa-lock'],
            ['route' => 'savings.recurring_deposits','label' => 'Recurring Deposits','icon' => 'fa-repeat'],
        ],
    ],

    'reports' => [
        'name'      => 'Reports',
        'icon'      => 'fa-chart-simple',
        'color'     => '#0ea5e9',
        'tagline'   => 'Portfolio, PAR aging, collections, client survival & operational analytics.',
        'group'     => 'Reports',
        'install'   => 'side',
        'feature'   => 'reports',
        'menu-order' => 65,
        'menu'      => [
            ['route' => 'reports.portfolio',           'label' => 'Portfolio Report',       'icon' => 'fa-briefcase'],
            ['route' => 'reports.par',                  'label' => 'PAR Report',             'icon' => 'fa-chart-pie'],
            ['route' => 'reports.par_aging',            'label' => 'PAR Aging',              'icon' => 'fa-hourglass-half'],
            ['route' => 'reports.collections',          'label' => 'Collections',            'icon' => 'fa-hand-holding-usd'],
            ['route' => 'reports.client_survival',      'label' => 'Client Survival',        'icon' => 'fa-users'],
            ['route' => 'reports.operations',           'label' => 'Operations',             'icon' => 'fa-tachometer-alt'],
            ['route' => 'reports.portfolio_trend',      'label' => 'Portfolio Trend',        'icon' => 'fa-chart-line'],
            ['route' => 'reports.loan_product_performance', 'label' => 'Loan Product Performance','icon' => 'fa-ranking-star'],
        ],
    ],

    'admin' => [
        'name'      => 'Admin & Settings',
        'icon'      => 'fa-user-cog',
        'color'     => '#334155',
        'tagline'   => 'Users, branches, institutions, system settings & audit trails.',
        'group'     => 'Admin',
        'install'   => 'core',     // system-level, always installed
        'feature'   => null,
        'menu-order' => 90,
        'menu'      => [
            ['route' => 'users.index',          'label' => 'Users',            'icon' => 'fa-user-cog'],
            ['route' => 'admin.branches',       'label' => 'Branches',         'icon' => 'fa-building'],
            ['route' => 'admin.institutions',   'label' => 'Institutions',     'icon' => 'fa-university'],
            ['route' => 'settings.index',       'label' => 'Settings',         'icon' => 'fa-wrench'],
            ['route' => 'admin.audit',          'label' => 'Audit Trail',      'icon' => 'fa-clipboard-list'],
            ['route' => 'admin.logs',           'label' => 'System Logs',      'icon' => 'fa-list'],
        ],
    ],
];