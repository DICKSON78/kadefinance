@php
    // VICOBA tabs are group/member-scoped; resolve once so the closures below see them.
    $vicobaGroup = $vicobaGroup ?? null;
    $vicobaMember = $vicobaMember ?? null;
    $vMemberId = $vicobaMember
        ? $vicobaMember->id
        : ($vicobaGroup ? $vicobaGroup->vicobaMembers()->where('is_active', true)->value('id') : null);

    $tabsets = [
        'loans' => [
            ['loans.index', 'All Loans'],
            ['loans.applications', 'Applications'],
            ['loans.pending', 'Pending'],
            ['loans.active', 'Active'],
            ['loans.disbursements', 'Disbursements'],
            ['loans.repayments', 'Repayments'],
            ['loans.completed', 'Completed'],
            ['loans.products', 'Products'],
            ['loans.calculator', 'Calculator'],
        ],
        'savings' => [
            ['savings.index', 'Accounts'],
            ['savings.products', 'Products'],
            ['savings.fixed_deposits', 'Fixed Deposits'],
            ['savings.recurring_deposits', 'Recurring Deposits'],
        ],
        'accounting' => [
            ['accounting.coa', 'Chart of Accounts'],
            ['accounting.journals', 'Journal'],
            ['accounting.ledger', 'General Ledger'],
            ['accounting.trial_balance', 'Trial Balance'],
            ['accounting.income_statement', 'P&L'],
            ['accounting.balance_sheet', 'Balance Sheet'],
            ['accounting.cash_flow', 'Cash Flow'],
            ['accounting.reconciliation.index', 'Bank Recon'],
            ['accounting.loan_fund', 'Loan Fund'],
            ['accounting.provisions', 'Provisions'],
            ['accounting.charges', 'Charges'],
            ['accounting.periods', 'Periods'],
        ],
        'compliance' => [
            ['compliance.index', 'Centre'],
            ['compliance.bot.index', 'MSP2 Returns'],
            ['compliance.classification', 'Classification'],
            ['compliance.statistical', 'Statistical'],
            ['compliance.ctr', 'Large Cash (CTR)'],
            ['compliance.str', 'Suspicious (STR)'],
            ['compliance.dormant', 'Dormant'],
            ['compliance.rates', 'Lending Rates'],
            ['compliance.complaints', 'Complaints'],
        ],
        'payroll' => [
            ['payroll.index', 'Payroll'],
            ['payroll.employees', 'Employees'],
            ['payroll.payheads', 'Payheads'],
            ['payroll.leaves', 'Leaves'],
        ],
        'reports' => [
            ['reports.portfolio', 'Portfolio'],
            ['reports.par', 'PAR Report'],
            ['reports.par_aging', 'PAR Aging'],
            ['reports.collections', 'Collections'],
            ['reports.client_survival', 'Client Survival'],
            ['reports.operations', 'Operations'],
            ['reports.portfolio_trend', 'Portfolio Trend'],
            ['reports.loan_product_performance', 'Loan Product Performance'],
        ],
        // VICOBA submodules are group-scoped (and member-scoped for Passbook/Certificate).
        'vicoba' => [
            ['vicoba.index', 'Groups'],
            ['vicoba.show', 'Dashboard', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
            ['vicoba.meeting.create', 'Meeting Ledger', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
            ['vicoba.fund', 'Fund Ledger', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
            ['vicoba.shareout', 'Share-Out', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
            ['vicoba.reports', 'Cycle Report', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
            ['vicoba.passbook', 'Passbook', fn () => $vMemberId ? ['member' => $vMemberId] : null],
            ['vicoba.certificate', 'Certificate', fn () => $vMemberId ? ['member' => $vMemberId] : null],
            ['vicoba.edit', 'Settings', fn () => $vicobaGroup ? ['group' => $vicobaGroup->id] : null],
        ],
    ];

    $currentRoute = request()->route() ? request()->route()->getName() : '';
    $tabs = $tabsets[$module] ?? [];
    foreach ($tabs as $i => $tab) {
        $params = $tab[2] ?? [];
        $tabs[$i]['params'] = is_callable($params) ? $params() : $params;
        $tabs[$i]['active'] = $currentRoute === $tab[0]
            || str_starts_with($currentRoute, $tab[0].'.');
    }
    if (! collect($tabs)->contains('active', true) && $tabs && str_starts_with($currentRoute, $module.'.')) {
        $tabs[0]['active'] = true;
    }
@endphp
<div class="module-tabs no-print">
    @foreach($tabs as $tab)
        @continue($tab['params'] === null)
        <a href="{{ route($tab[0], $tab['params']) }}" class="kade-chip {{ $tab['active'] ? 'active' : '' }}">
            {{ $tab[1] }}
        </a>
    @endforeach
</div>