@extends('layouts.app')

@section('title', 'Compliance Centre - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-shield-halved"></i>
        </div>
        <div>
            <h1>Compliance Centre</h1>
            <p class="subtitle">BOT returns, AML/FIU obligations &amp; consumer protection</p>
        </div>
    </div>
</div>

<!-- Profile card -->
@if($institution)
<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Institution Compliance Profile</h3>
        <span class="text-xs text-gray-400">Bank of Tanzania licensing details</span>
    </div>
    <form method="POST" action="{{ route('compliance.profile') }}">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
            <div>
                <label class="kade-label">Institution Name</label>
                <x-form.input type="text" value="{{ $institution?->name }}" disabled />
            </div>
            <div>
                <label class="kade-label">MFI Tier</label>
                <x-form.select name="mfi_tier" id="mfiTier">
                    <option value="">— Select —</option>
                    @foreach (['Tier 2' => 'Tier 2 (Deposit-taking microfinance)', 'Tier 3' => 'Tier 3 (Non-deposit-taking loans only)', 'Tier 4' => 'Tier 4 (Approved by SACCOS/Licensed)', 'VICOBA' => 'VICOBA (Community Microfinance Group)'] as $k => $v)
                        <option value="{{ $k }}" {{ $institution?->mfi_tier === $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">BOT Licence No.</label>
                <x-form.input type="text" name="bot_license_no" value="{{ $institution?->bot_license_no }}" placeholder="e.g. MF/0001/2024" />
            </div>
            <div>
                <label class="kade-label">Licence Date</label>
                <x-form.input type="date" name="bot_registration_date" value="{{ $institution?->bot_registration_date?->format('Y-m-d') }}" />
            </div>
            <div>
                <label class="kade-label">TIN Number</label>
                <x-form.input type="text" name="tin_no" value="{{ $institution?->tin_no }}" placeholder="e.g. 123-456-789" />
            </div>
            <div>
                <label class="kade-label">Supervision</label>
                <x-form.select name="bot_supervision">
                    <option value="">— Select —</option>
                    @foreach ([ 'Deposit-taking' => 'Deposit-taking', 'Non-deposit-taking' => 'Non-deposit-taking'] as $k => $v)
                        <option value="{{ $k }}" {{ $institution?->bot_supervision === $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </div>
        <div class="mt-5 flex gap-3">
            <button type="submit" class="kade-btn kade-btn-primary">Save Profile</button>
            <button type="button" class="kade-btn kade-btn-outline" onclick="window.print()"><i class="fas fa-print"></i> Print Letterhead</button>
        </div>
    </form>
</div>
@else
<div class="card mb-6 px-6 py-5 flex items-center gap-4">
    <div class="section-icon"><i class="fas fa-globe"></i></div>
    <div>
        <p class="font-semibold text-gray-900">Super Admin view</p>
        <p class="text-sm text-gray-500 mt-0.5">The BOT compliance profile belongs to each tenant institution. Open an institution from the <a href="{{ route('saas.institutions') }}" class="font-semibold" style="color:#800020;">SaaS Console</a> to view its licensing details. Compliance returns below are platform-wide across all institutions.</p>
    </div>
</div>
@endif

<!-- Action cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    @php
        $cards = [
            ['blade' => 'classification', 'color' => '#7c3aed', 'icon' => 'fa-scale-balanced', 'label' => 'Loan Classification (BOT)',
             'desc' => 'Provisioning return: Pass, Watch, Substandard, Doubtful, Loss with required provisions.', 'meta' => 'NPL >90d: '. $nplLoans .' loans'],
            ['blade' => 'statistical', 'color' => '#0891b2', 'icon' => 'fa-table-columns', 'label' => 'Quarterly Statistical Return',
             'desc' => 'Portfolio, clients, savings, deposits and rates for the BOT quarterly return.', 'meta' => 'Gross portfolio & metrics by quarter'],
            ['blade' => 'ctr', 'color' => '#dc2626', 'icon' => 'fa-money-bill-wave', 'label' => 'CTR Register (FIU)',
             'desc' => 'Currency Transaction Report: cash payments above the reporting threshold.', 'meta' => 'Auto-sourced from repayments & savings'],
            ['blade' => 'str', 'color' => '#d97706', 'icon' => 'fa-triangle-exclamation', 'label' => 'STR Log (AML Act 2021)',
             'desc' => 'Suspicious Transaction Reports logged and tracked for FIU submission.', 'meta' => $strLogged .' logged STRs'],
            ['blade' => 'dormant', 'color' => '#64748b', 'icon' => 'fa-moon', 'label' => 'Dormant Accounts',
             'desc' => 'Inactive savings accounts for escheatment and customer due-diligence follow-up.', 'meta' => $dormantCount .' dormant accounts'],
            ['blade' => 'complaints', 'color' => '#14b8a6', 'icon' => 'fa-headset', 'label' => 'Consumer Complaints',
             'desc' => 'Complaint register with BOT consumer-protection SLA tracking.', 'meta' => $openComplaints .' open complaints'],
            ['blade' => 'rates', 'color' => '#059669', 'icon' => 'fa-percent', 'label' => 'Lending Rates Return',
             'desc' => 'Effective lending rates by product for pricing supervision.', 'meta' => 'Rate & portfolio by product'],
            ['blade' => 'fiu', 'color' => '#1d4ed8', 'icon' => 'fa-landmark', 'label' => 'FIU Submission',
             'desc' => 'Consolidated CTR + STR file for the Financial Intelligence Unit (AML Act 2021).', 'meta' => 'One CSV: CTR & STR sections'],
            ['blade' => 'crb', 'color' => '#0f766e', 'icon' => 'fa-file-contract', 'label' => 'CRB Credit Information',
             'desc' => 'Consented borrower credit data export for Credit Reference Bureau reporting (Reg 38).', 'meta' => 'Only consented clients reported'],
            ['blade' => 'bot.index', 'color' => '#166534', 'icon' => 'fa-file-invoice-dollar', 'label' => 'BOT MSP2 Returns',
             'desc' => 'Statutory quarterly returns MSP2_01–MSP2_10: Balance Sheet, Income, Sectoral Loans, Rates, Liquid Assets, Complaints, Deposits & Borrowings, Agent Balances, Disbursements and Geography.', 'meta' => 'Draft & submit workflow per calendar quarter'],
            ['blade' => 'index', 'color' => '#800020', 'icon' => 'fa-print', 'label' => 'Print All Reports',
             'desc' => 'Every report prints to A4/BOT format via your browser or PDF export.', 'meta' => 'Use the Print button on each report'],
        ];
    @endphp
    @foreach ($cards as $card)
    <a href="{{ route('compliance.'.$card['blade']) }}" class="card p-5 block hoverable-card">
        <div class="flex items-start gap-3">
            <div class="stat-icon" style="background:{{ $card['color'] }}18;"><i class="fas {{ $card['icon'] }}" style="color:{{ $card['color'] }};"></i></div>
            <div class="flex-1">
                <h3 class="font-semibold text-gray-900">{{ $card['label'] }}</h3>
                <p class="text-xs text-gray-500 mt-1 leading-relaxed">{{ $card['desc'] }}</p>
                <p class="text-xs font-medium mt-2" style="color:{{ $card['color'] }};"><i class="fas fa-circle-info"></i> {{ $card['meta'] }}</p>
            </div>
        </div>
    </a>
    @endforeach
</div>
@endsection