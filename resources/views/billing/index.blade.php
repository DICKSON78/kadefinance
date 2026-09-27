@extends('layouts.app')

@section('title', 'Plan & Billing - KADEFinance')

@section('content')
@php
    $inst = $institution;
    $sub = $subscription;
    $plan = $sub?->plan;
    $featureKeys = [
        'clients_limit' => ['limit' => 'clients_limit', 'label' => 'Client Capacity'],
        'branches_limit' => ['limit' => 'branches_limit', 'label' => 'Branches'],
        'users_limit' => ['limit' => 'users_limit', 'label' => 'Users'],
    ];
    $featureFlags = [
        'payroll' => 'Payroll & NSSF/PAYE',
        'compliance' => 'BOT Compliance & Returns',
        'vicoba' => 'VICOBA Meetings',
        'savings' => 'Savings & Deposits',
        'reports' => 'Reports & Print',
        'csv_export' => 'CSV Exports',
        'pdf_reports' => 'PDF Returns (dompdf)',
        'ai_credit_score' => 'AI Credit Scoring',
    ];
@endphp
<x-page-head icon="fa-receipt" title="Plan & Billing" subtitle="{{ $platformMode ? 'Platform — subscription & billing is per tenant institution' : $inst->name . ' — subscription, usage limits & invoices (TZS)' }}">
    <x-slot:actions>
        <a href="{{ route('compliance.index') }}" class="kade-btn kade-btn-outline no-print"><i class="fas fa-shield-halved"></i> Compliance Profile</a>
    </x-slot:actions>
</x-page-head>

@if ($platformMode)
<div class="card mb-6 px-6 py-5 flex items-center gap-4">
    <div class="section-icon"><i class="fas fa-globe"></i></div>
    <div>
        <p class="font-semibold text-gray-900">Super Admin view</p>
        <p class="text-sm text-gray-500 mt-0.5">Plans, subscriptions and invoices are managed per tenant. Open an institution from the <a href="{{ route('saas.institutions') }}" class="font-semibold" style="color:#800020;">SaaS Console</a> to view or change its plan and billing.</p>
    </div>
</div>
@else

@if (!$inst->onboarding_complete)
<div class="card mb-6" style="border-color:#fde68a; background:#fffbeb;">
    <div class="card-body">
        <div class="flex items-center gap-3">
            <div class="section-icon" style="background: rgba(217,119,6,0.12); color:#d97706;"><i class="fas fa-screwdriver-wrench"></i></div>
            <div>
                <h3 class="font-semibold text-gray-900">Finish your onboarding to go live</h3>
                <p class="text-sm text-gray-600 mt-1">Complete the compliance profile (MFI tier, BOT licence, TIN) and choose a plan to launch.</p>
            </div>
        </div>
        <ul class="grid md:grid-cols-4 gap-3 mt-4">
            <li class="flex items-center gap-2 text-sm {{ $onboardingChecklist['mfiTier'] ? 'text-green-600' : 'text-gray-500' }}">
                <i class="fas fa-{{ $onboardingChecklist['mfiTier'] ? 'check-circle' : 'circle' }}"></i> MFI Tier selected
            </li>
            <li class="flex items-center gap-2 text-sm {{ $onboardingChecklist['botLicence'] ? 'text-green-600' : 'text-gray-500' }}">
                <i class="fas fa-{{ $onboardingChecklist['botLicence'] ? 'check-circle' : 'circle' }}"></i> BOT Licence number
            </li>
            <li class="flex items-center gap-2 text-sm {{ $onboardingChecklist['tin'] ? 'text-green-600' : 'text-gray-500' }}">
                <i class="fas fa-{{ $onboardingChecklist['tin'] ? 'check-circle' : 'circle' }}"></i> TIN number
            </li>
            <li class="flex items-center gap-2 text-sm {{ $onboardingChecklist['planChosen'] ? 'text-green-600' : 'text-gray-500' }}">
                <i class="fas fa-{{ $onboardingChecklist['planChosen'] ? 'check-circle' : 'circle' }}"></i> Plan chosen
            </li>
        </ul>
    </div>
</div>
@endif

@if ($sub && $sub->status === 'Trial')
<div class="card mb-6" style="border-color:#e8b44c; background:linear-gradient(90deg,#1a0a0e 0%,#44000f 60%,#800020 100%);">
    <div class="card-body">
        <div class="flex flex-wrap items-center gap-4">
            <div class="h-11 w-11 rounded-full flex items-center justify-center shrink-0" style="background:rgba(232,180,76,.15);border:1px solid #e8b44c;">
                <i class="fas fa-gift" style="color:#e8b44c;"></i>
            </div>
            <div class="flex-1 min-w-[200px]">
                <h3 class="font-semibold" style="color:#e8b44c;">You're on the free trial — upgrade to keep full access</h3>
                <p class="text-sm" style="color:rgba(255,255,255,.85);">
                    {{ $sub->trial_ends_at ? 'Trial runs until ' . $sub->trial_ends_at->format('d M Y') . '. ' : '' }}
                    Choose a plan below to continue without interruption when it ends.
                </p>
            </div>
            <a href="#choose-plan" class="kade-btn kade-btn-gold shrink-0 no-print"><i class="fas fa-rocket"></i> Upgrade Now</a>
        </div>
    </div>
</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon"><i class="fas fa-receipt"></i></div>
                Current Plan
            </h3>
        </div>
        <div class="card-body">
            @if ($plan)
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-bold" style="color:#800020;">{{ $plan->name }}</h2>
                    <p class="text-sm text-gray-500 mt-1">TZS {{ number_format($plan->monthly_price) }} / month</p>
                </div>
                <span class="badge {{ $sub->status === 'Trial' ? 'badge-amber' : 'badge-green' }}">{{ $sub->status }}</span>
            </div>
            @if ($sub->status === 'Trial' && $sub->trial_ends_at)
                <p class="text-xs text-amber-600 mt-3"><i class="fas fa-hourglass-half"></i> Trial ends {{ $sub->trial_ends_at->format('d M Y') }}</p>
            @endif
            @else
            <p class="text-sm text-gray-500">No plan selected yet.</p>
            @endif
            <a href="{{ route('compliance.index') }}" class="kade-btn kade-btn-gold w-full mt-4 no-print"><i class="fas fa-pen"></i> Onboarding Settings</a>
        </div>
    </div>

    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon" style="background: rgba(232,180,76,0.16); color:#9c6117;"><i class="fas fa-gauge-high"></i></div>
                Usage vs Limits
            </h3>
            <span class="text-xs text-gray-400">Based on your {{ $plan?->name ?? 'Trial' }} plan</span>
        </div>
        <div class="card-body space-y-4">
            @foreach ($usage as $key => $u)
            <div>
                <div class="flex justify-between text-sm mb-1.5">
                    <span class="font-medium text-gray-700">{{ $u['label'] }}</span>
                    <span class="text-gray-500 tabular-nums">{{ number_format($u['used']) }} / {{ $u['limit'] >= PHP_INT_MAX ? 'Unlimited' : number_format($u['limit']) }}</span>
                </div>
                <div class="progress">
                    <div class="progress-fill {{ $u['pct'] >= 100 ? 'bg-red-500' : ($u['pct'] >= 80 ? 'gold' : 'brand') }}"
                         style="width: {{ min(100, $u['pct']) }}%;"></div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>

<div class="card mb-6" id="choose-plan">
    <div class="card-header">
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
            <div class="section-icon" style="background: rgba(232,180,76,0.16); color:#9c6117;"><i class="fas fa-layer-group"></i></div>
            Choose a Plan
        </h3>
        <span class="text-xs text-gray-400">Billed monthly in Tanzanian Shillings · annual plans save up to 25%</span>
    </div>
    <div class="grid md:grid-cols-4 gap-4 p-5">
        @foreach ($plans as $p)
        @php $isCurrent = $sub && $sub->plan_id === $p->id; @endphp
        <div class="plan-tier{{ $isCurrent ? ' plan-tier-current' : '' }} rounded-xl border{{ $isCurrent ? '' : ' border-gray-200' }} p-4 flex flex-col">
            <div class="flex items-center justify-between">
                <h4 class="font-bold text-gray-900">{{ $p->name }}</h4>
                @if ($isCurrent)
                <span class="badge badge-brand text-[10px]">CURRENT</span>
                @endif
            </div>
            <p class="text-2xl font-bold mt-2 text-gray-900 tabular-nums">
                TZS {{ number_format($p->monthly_price) }}<span class="text-xs font-normal text-gray-400">/mo</span>
            </p>
            <ul class="text-xs text-gray-600 mt-3 space-y-1.5 flex-1">
                <li class="flex items-center gap-1.5"><i class="fas fa-circle-check text-green-500"></i>{{ $p->limit('clients_limit') >= PHP_INT_MAX ? 'Unlimited' : number_format($p->limit('clients_limit')) }} clients</li>
                <li class="flex items-center gap-1.5"><i class="fas fa-circle-check text-green-500"></i>{{ $p->limit('branches_limit') >= PHP_INT_MAX ? 'Unlimited' : $p->limit('branches_limit') }} branches</li>
                <li class="flex items-center gap-1.5"><i class="fas fa-circle-check text-green-500"></i>{{ $p->limit('users_limit') >= PHP_INT_MAX ? 'Unlimited' : $p->limit('users_limit') }} users</li>
                @foreach (['payroll' => 'Payroll + PAYE/NSSF', 'compliance' => 'BOT compliance', 'vicoba' => 'VICOBA', 'pdf_reports' => 'PDF returns', 'ai_credit_score' => 'AI credit score'] as $k => $lbl)
                <li class="flex items-center gap-1.5">
                    <i class="fas fa-{{ $p->isFeatureEnabled($k) ? 'circle-check text-green-500' : 'circle-xmark text-gray-300' }}"></i>{{ $lbl }}
                </li>
                @endforeach
            </ul>
            @if (!$isCurrent)
            <form method="POST" action="{{ route('billing.plan') }}" class="mt-4">
                @csrf
                <input type="hidden" name="plan_id" value="{{ $p->id }}">
                <button type="submit" class="kade-btn {{ $p->monthly_price > ($plan?->monthly_price ?? 0) ? 'kade-btn-primary' : 'kade-btn-outline' }} w-full !py-2 text-sm">
                    {{ $p->monthly_price == 0 ? 'Free' : 'Choose ' . $p->name }}
                </button>
            </form>
            @endif
        </div>
        @endforeach
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
            <div class="section-icon"><i class="fas fa-file-invoice-dollar"></i></div>
            Billing Invoices
        </h3>
        <form method="POST" action="{{ route('billing.invoice') }}" class="flex items-center gap-2 no-print">
            @csrf
            <x-form.input type="month" name="billing_period" class="!w-40" value="{{ now()->format('Y-m') }}" required />
            <button type="submit" class="kade-btn kade-btn-gold"><i class="fas fa-plus"></i> Generate</button>
        </form>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Invoice No</th>
                    <th>Period</th>
                    <th class="text-right">Amount</th>
                    <th>Issued</th>
                    <th>Due</th>
                    <th>Status</th>
                    <th class="no-print"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($invoices as $inv)
                <tr>
                    <td class="font-semibold" style="color:#800020;">{{ $inv->invoice_no }}</td>
                    <td>{{ \Carbon\Carbon::createFromFormat('Y-m', $inv->billing_period)->format('M Y') }}</td>
                    <td class="text-right font-semibold tabular-nums">TZS {{ number_format($inv->amount, 2) }}</td>
                    <td>{{ $inv->issued_at->format('d/m/Y') }}</td>
                    <td>{{ $inv->due_date?->format('d/m/Y') ?? '—' }}</td>
                    <td>
                        <span class="badge {{ $inv->status === 'Paid' ? 'badge-green' : ($inv->status === 'Overdue' ? 'badge-red' : 'badge-amber') }}">
                            {{ $inv->status }}
                        </span>
                        @if ($inv->payment_method)
                        <span class="block text-[10px] text-gray-400 mt-0.5">{{ $inv->payment_method }}</span>
                        @endif
                    </td>
                    <td class="text-right no-print">
                        @if ($inv->status !== 'Paid')
                        <form method="POST" action="{{ route('billing.invoice.paid', $inv->id) }}" class="flex items-center gap-1 justify-end">
                            @csrf
                            <x-form.select name="payment_method" class="!py-1 !px-2 text-xs w-32">
                                @foreach (['Bank Transfer', 'Mobile Money', 'Cash', 'Card'] as $pm)
                                    <option value="{{ $pm }}">{{ $pm }}</option>
                                @endforeach
                            </x-form.select>
                            <button type="submit" class="kade-btn kade-btn-primary !py-1 !px-2 text-xs"><i class="fas fa-check"></i> Paid</button>
                        </form>
                        @else
                        <span class="text-xs text-green-600"><i class="fas fa-circle-check"></i></span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center py-8 text-gray-400">No invoices yet. Generate one for the current month above.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection