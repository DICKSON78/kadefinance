<?php

/*
|--------------------------------------------------------------------------
| FedhaDesk App Registry
|--------------------------------------------------------------------------
| The single description of every app. The launcher, the sidebar, the module
| tabs, the App Store, the plan editor and the route gate all read it (see
| App\Support\AppRegistry), so an app is added or changed here only.
|
| install  'core' is always on; 'side' can be installed per institution.
| short    a shorter name for the sidebar tiles, when the name is long.
| feature  the plan feature that includes the app; null means every plan.
| routes   route name patterns that belong to the app.
| menu     its screens. `can` narrows who sees an entry beyond the route's own
|          `can:` middleware; `scope` marks a screen of one group or member,
|          shown as a tab there; `action` marks a form without its own screen;
|          `section` groups entries under a heading in the sidebar.
*/

return [

    'accounting' => [
        'name' => 'Accounting',
        'icon' => 'ph-book',
        'color' => '#2f5d5b',
        'tagline' => 'Double-entry ledgers, statements & bank reconciliation.',
        'group' => 'Accounting',
        'install' => 'side',
        'feature' => 'accounting',
        'menu-order' => 20,
        'routes' => ['accounting.*'],
        'menu' => [
            ['route' => 'accounting.coa',             'label' => 'Chart of Accounts',  'icon' => 'ph-list-bullets', 'section' => 'Ledgers'],
            ['route' => 'accounting.expenses', 'label' => 'Expenses', 'icon' => 'ph-wallet', 'section' => 'Ledgers'],
            ['route' => 'accounting.journals',        'label' => 'Journal',            'icon' => 'ph-notebook', 'section' => 'Ledgers'],
            ['route' => 'accounting.ledger',          'label' => 'General Ledger',     'icon' => 'ph-book-open', 'section' => 'Ledgers'],
            ['route' => 'accounting.trial_balance',   'label' => 'Trial Balance',      'icon' => 'ph-scales', 'section' => 'Statements'],
            ['route' => 'accounting.income_statement', 'label' => 'P&L Statement',      'icon' => 'ph-chart-line-up', 'section' => 'Statements'],
            ['route' => 'accounting.balance_sheet',   'label' => 'Balance Sheet',      'icon' => 'ph-invoice', 'section' => 'Statements'],
            ['route' => 'accounting.cash_flow',       'label' => 'Cash Flow',          'icon' => 'ph-money-wavy', 'section' => 'Statements'],
            ['route' => 'accounting.reconciliation.index', 'label' => 'Bank Reconciliation', 'icon' => 'ph-handshake', 'section' => 'Ledgers'],
            ['route' => 'accounting.loan_fund',       'label' => 'Loan Fund',          'icon' => 'ph-coins', 'section' => 'Lending funds'],
            ['route' => 'accounting.provisions',      'label' => 'Provisions',         'icon' => 'ph-shield-check', 'section' => 'Lending funds'],
            ['route' => 'accounting.charges',         'label' => 'Charges',            'icon' => 'ph-receipt', 'section' => 'Setup'],
            ['route' => 'accounting.periods',         'label' => 'Periods',            'icon' => 'ph-calendar-blank', 'section' => 'Setup'],
        ],
    ],

    'vicoba' => [
        'name' => 'VICOBA',
        'icon' => 'ph-house-line',
        'color' => '#4d7c0f',
        'tagline' => 'Weekly savings groups: cycles, shares, internal loans, social fund, fines & share-out.',
        'group' => 'VICOBA',
        'install' => 'side',
        'feature' => 'vicoba',
        'menu-order' => 40,
        'routes' => ['vicoba.*'],
        'menu' => [
            ['route' => 'vicoba.index',         'label' => 'VICOBA Groups',        'icon' => 'ph-house-line'],
            ['route' => 'vicoba.council.index', 'label' => 'Council Loans',        'icon' => 'ph-bank'],
            ['route' => 'vicoba.show',          'label' => 'Group Dashboard',      'icon' => 'ph-house', 'scope' => 'group'],
            ['route' => 'vicoba.meeting.create', 'label' => 'Meeting Ledger',       'icon' => 'ph-calendar-dots', 'scope' => 'group'],
            ['route' => 'vicoba.fund',          'label' => 'Fund Ledger',          'icon' => 'ph-scales', 'scope' => 'group'],
            ['route' => 'vicoba.social.out',    'label' => 'Social Fund Payout',   'icon' => 'ph-first-aid-kit', 'action' => true],
            ['route' => 'vicoba.fund.adjust',   'label' => 'Fund Adjustments',     'icon' => 'ph-pencil-simple', 'action' => true],
            ['route' => 'vicoba.shareout',      'label' => 'Share-Out / Cycle',    'icon' => 'ph-hand-heart', 'scope' => 'group'],
            ['route' => 'vicoba.reports',       'label' => 'Cycle Report & PDF',   'icon' => 'ph-chart-bar', 'scope' => 'group'],
            ['route' => 'vicoba.council.show',  'label' => 'Council Loan',         'icon' => 'ph-seal-check', 'scope' => 'group'],
            ['route' => 'vicoba.passbook',      'label' => 'Member Passbook',      'icon' => 'ph-book-open', 'scope' => 'member'],
            ['route' => 'vicoba.certificate',   'label' => 'Share Certificate',    'icon' => 'ph-medal', 'scope' => 'member'],
            ['route' => 'vicoba.edit',          'label' => 'Group Settings',       'icon' => 'ph-gear-six', 'scope' => 'group'],
        ],
    ],

    'payroll' => [
        'name' => 'Payroll',
        'icon' => 'ph-money',
        'color' => '#6e72a8',
        'tagline' => 'Staff salaries, NSSF/SDL/WCF & PAYE compliance, payslips.',
        'group' => 'Payroll',
        'install' => 'side',
        'feature' => 'payroll',
        'menu-order' => 50,
        'routes' => ['payroll.*'],
        'menu' => [
            ['route' => 'payroll.index',    'label' => 'Payroll',    'icon' => 'ph-money'],
            ['route' => 'payroll.employees', 'label' => 'Employees',  'icon' => 'ph-users-three'],
            ['route' => 'payroll.payheads', 'label' => 'Payheads',   'icon' => 'ph-coins'],
            ['route' => 'payroll.statutory', 'label' => 'Statutory Returns', 'icon' => 'ph-bank'],
            ['route' => 'payroll.leaves',   'label' => 'Leaves',     'icon' => 'ph-calendar-minus'],
        ],
    ],

    'compliance' => [
        'name' => 'Compliance',
        'icon' => 'ph-gavel',
        'color' => '#4e5186',
        'tagline' => 'BOT returns & reporting, AML CTR/STR, complaints & borrower categories.',
        'group' => 'Compliance',
        'install' => 'side',
        'feature' => 'compliance',
        'menu-order' => 60,
        'routes' => ['compliance.*'],
        'menu' => [
            ['route' => 'compliance.index',         'label' => 'Compliance Centre', 'icon' => 'ph-shield-check'],
            ['route' => 'compliance.bot.index',     'label' => 'MSP2 Returns',      'icon' => 'ph-invoice'],
            ['route' => 'compliance.classification', 'label' => 'Classification',    'icon' => 'ph-stack'],
            ['route' => 'compliance.statistical',   'label' => 'Statistical Return', 'icon' => 'ph-chart-bar'],
            ['route' => 'compliance.ctr',           'label' => 'Large Cash (CTR)',  'icon' => 'ph-money-wavy'],
            ['route' => 'compliance.str',           'label' => 'Suspicious (STR)',  'icon' => 'ph-eye'],
            ['route' => 'compliance.dormant',       'label' => 'Dormant Accounts',  'icon' => 'ph-moon'],
            ['route' => 'compliance.fiu', 'label' => 'FIU Report', 'icon' => 'ph-file-magnifying-glass'],
            ['route' => 'compliance.crb', 'label' => 'Credit Bureau File', 'icon' => 'ph-identification-card'],
            ['route' => 'compliance.rates',         'label' => 'Lending Rates',     'icon' => 'ph-percent'],
            ['route' => 'compliance.complaints',    'label' => 'Complaints',        'icon' => 'ph-chats'],
        ],
    ],

    'credit' => [
        'name' => 'Credit Profile',
        'short' => 'Credit',
        'icon' => 'ph-brain',
        'color' => '#a8660f',
        'tagline' => 'AI decision-support scorecard & early-warning watchlist.',
        'group' => 'Credit',
        'install' => 'side',
        'feature' => 'ai_credit_score',
        'menu-order' => 70,
        'routes' => ['credit.*'],
        'menu' => [
            ['route' => 'credit.index',   'label' => 'AI Assessment', 'icon' => 'ph-brain'],
            ['route' => 'credit.monitor', 'label' => 'Watchlist',     'icon' => 'ph-bell'],
        ],
    ],

    'mfi' => [
        'name' => 'MFI Core',
        'icon' => 'ph-money-wavy',
        'color' => '#c2552f',
        'tagline' => 'Borrowers, groups & guarantors plus the full loan cycle, from application to closure.',
        'group' => 'MFI',
        'install' => 'core',     // core app — always installed
        'feature' => null,
        'menu-order' => 5,
        'routes' => ['clients.*', 'centers.*', 'loans.*'],
        'menu' => [
            ['route' => 'clients.index',         'label' => 'Borrowers',         'icon' => 'ph-users-three', 'section' => 'Clients'],
            ['route' => 'clients.groups',        'label' => 'Teams',              'icon' => 'ph-stack', 'can' => 'clients.manage', 'section' => 'Clients'],
            ['route' => 'clients.guarantors',    'label' => 'Guarantors',         'icon' => 'ph-handshake', 'can' => 'clients.manage', 'section' => 'Clients'],
            ['route' => 'centers.index',         'label' => 'Centers & Meetings', 'icon' => 'ph-map-pin', 'section' => 'Clients'],
            ['route' => 'loans.index',           'label' => 'Loans',              'icon' => 'ph-money-wavy', 'section' => 'Loans'],
            ['route' => 'loans.applications',    'label' => 'Applications',       'icon' => 'ph-tray', 'section' => 'Loans'],
            ['route' => 'loans.pending',         'label' => 'Pending',            'icon' => 'ph-clock', 'section' => 'Loans'],
            ['route' => 'loans.active',          'label' => 'Active',             'icon' => 'ph-check-circle', 'section' => 'Loans'],
            ['route' => 'loans.disbursements',   'label' => 'Disbursements',      'icon' => 'ph-hand-deposit', 'section' => 'Loans'],
            ['route' => 'loans.repayments',      'label' => 'Repayments',         'icon' => 'ph-arrow-u-up-left', 'section' => 'Loans'],
            ['route' => 'loans.late', 'label' => 'Late Loans', 'icon' => 'ph-phone-call', 'section' => 'Loans'],
            ['route' => 'loans.completed',       'label' => 'Completed',          'icon' => 'ph-checks', 'section' => 'Loans'],
            ['route' => 'loans.collaterals',     'label' => 'Collateral',         'icon' => 'ph-shield-check', 'section' => 'Loans'],
            ['route' => 'loans.products',        'label' => 'Loan Products',      'icon' => 'ph-tag', 'section' => 'Setup'],
            ['route' => 'loans.calculator',      'label' => 'Calculator',         'icon' => 'ph-calculator', 'section' => 'Setup'],
        ],
    ],

    'savings' => [
        'name' => 'Savings & Deposits',
        'short' => 'Savings',
        'icon' => 'ph-piggy-bank',
        'color' => '#2e7d5b',
        'tagline' => 'Savings accounts, fixed & recurring deposits and interest posting.',
        'group' => 'Savings',
        'install' => 'side',
        'feature' => 'savings',
        'menu-order' => 10,
        'routes' => ['savings.*'],
        'menu' => [
            ['route' => 'savings.index',              'label' => 'Savings Accounts',   'icon' => 'ph-piggy-bank'],
            ['route' => 'savings.dashboard',          'label' => 'Overview',           'icon' => 'ph-gauge'],
            ['route' => 'savings.products',           'label' => 'Savings Products',   'icon' => 'ph-package'],
            ['route' => 'savings.fixed_deposits',     'label' => 'Fixed Deposits',     'icon' => 'ph-lock-simple'],
            ['route' => 'savings.recurring_deposits', 'label' => 'Recurring Deposits', 'icon' => 'ph-repeat'],
            ['route' => 'savings.post_interest',      'label' => 'Post Interest',      'icon' => 'ph-percent'],
        ],
    ],

    'insurance' => [
        'name' => 'Loan Insurance',
        'short' => 'Insurance',
        'icon' => 'ph-shield-check',
        'color' => '#5f6299',
        'tagline' => 'Insurance on loans: insurers, premiums, who is covered, and claims.',
        'group' => 'Insurance',
        'install' => 'side',
        'feature' => null,
        'menu-order' => 15,
        'routes' => ['insurance.*'],
        'menu' => [
            ['route' => 'insurance.index', 'label' => 'Overview',      'icon' => 'ph-gauge'],
            ['route' => 'insurance.loans', 'label' => 'Insured Loans', 'icon' => 'ph-shield-check'],
            ['route' => 'insurance.claims', 'label' => 'Claims', 'icon' => 'ph-first-aid-kit'],
            ['route' => 'insurance.insurers', 'label' => 'Insurers & Premiums', 'icon' => 'ph-umbrella'],
        ],
    ],

    'reports' => [
        'name' => 'Reports',
        'icon' => 'ph-chart-bar',
        'color' => '#3f7c79',
        'tagline' => 'Portfolio, PAR aging, collections, client survival & operational analytics.',
        'group' => 'Reports',
        'install' => 'side',
        'feature' => 'reports',
        'menu-order' => 65,
        'routes' => ['reports.*'],
        'menu' => [
            ['route' => 'reports.portfolio',           'label' => 'Portfolio Report',       'icon' => 'ph-briefcase'],
            ['route' => 'reports.par',                  'label' => 'PAR Report',             'icon' => 'ph-chart-pie-slice'],
            ['route' => 'reports.par_aging',            'label' => 'PAR Aging',              'icon' => 'ph-hourglass-medium'],
            ['route' => 'reports.collections',          'label' => 'Collections',            'icon' => 'ph-money-wavy'],
            ['route' => 'reports.client_survival',      'label' => 'Client Survival',        'icon' => 'ph-users-three'],
            ['route' => 'reports.branches',             'label' => 'Branch Performance',     'icon' => 'ph-map-trifold', 'can' => 'reports.branches'],
            ['route' => 'reports.gender',               'label' => 'Women & Men',            'icon' => 'ph-gender-intersex'],
            ['route' => 'reports.operations',           'label' => 'Operations',             'icon' => 'ph-gauge'],
            ['route' => 'reports.portfolio_trend',      'label' => 'Portfolio Trend',        'icon' => 'ph-chart-line-up'],
            ['route' => 'reports.loan_product_performance', 'label' => 'Loan Product Performance', 'icon' => 'ph-ranking'],
        ],
    ],

    'admin' => [
        'name' => 'Admin & Settings',
        'short' => 'Admin',
        'icon' => 'ph-user-gear',
        'color' => '#52606d',
        'tagline' => 'Users, branches, institutions, system settings & audit trails.',
        'group' => 'Admin',
        'install' => 'core',     // system-level, always installed
        'feature' => null,
        'menu-order' => 90,
        'routes' => ['admin.*', 'users.*', 'settings.*', 'notifications.*', 'billing.*', 'app.store.*'],
        'menu' => [
            ['route' => 'users.index',          'label' => 'Users',            'icon' => 'ph-user-gear'],
            ['route' => 'admin.branches',       'label' => 'Branches',         'icon' => 'ph-buildings'],
            ['route' => 'admin.institutions',   'label' => 'Institutions',     'icon' => 'ph-bank'],
            ['route' => 'settings.index',       'label' => 'Settings',         'icon' => 'ph-wrench'],
            ['route' => 'admin.audit',          'label' => 'Audit Trail',      'icon' => 'ph-clipboard-text'],
            ['route' => 'admin.logs',           'label' => 'System Logs',      'icon' => 'ph-list-bullets'],
            ['route' => 'app.store.index',      'label' => 'App Store',        'icon' => 'ph-storefront'],
            ['route' => 'billing.index',        'label' => 'Plan & Billing',   'icon' => 'ph-receipt'],
        ],
    ],

    // The platform owner's own app. It never appears in a tenant's App Store.
    'saas' => [
        'name' => 'SaaS Console',
        'short' => 'SaaS',
        'icon' => 'ph-cloud',
        'color' => '#1b3a39',
        'tagline' => 'Institutions, plans, app catalogue and payments across the platform.',
        'group' => 'Platform',
        'install' => 'core',
        'platform' => true,
        'feature' => null,
        'menu-order' => 100,
        'routes' => ['saas.*'],
        'menu' => [
            ['route' => 'saas.dashboard',    'label' => 'Console',         'icon' => 'ph-cloud'],
            ['route' => 'saas.institutions', 'label' => 'Tenants',         'icon' => 'ph-bank'],
            ['route' => 'saas.plans',        'label' => 'Plans & Pricing', 'icon' => 'ph-tag'],
            ['route' => 'saas.apps',         'label' => 'App Catalogue',   'icon' => 'ph-storefront'],
            ['route' => 'saas.payments',     'label' => 'Payments',        'icon' => 'ph-credit-card'],
        ],
    ],
];
