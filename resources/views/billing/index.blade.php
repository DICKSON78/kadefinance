@extends('layouts.app')

@section('title', 'Plan & Billing - FedhaDesk')

@section('content')
@php
    $plan = $subscription?->plan;
    $limitText = fn (int $limit) => $limit >= PHP_INT_MAX ? 'Unlimited' : number_format($limit);
    $openInvoice = $invoices->whereIn('status', ['Pending', 'Overdue'])->sortBy('due_date')->first();
    $statusTone = ['Paid' => 'green', 'Overdue' => 'red', 'Pending' => 'amber'];
@endphp

<x-page-head title="Plan &amp; Billing" :subtitle="$platformMode ? 'Plans and invoices belong to each institution' : e($institution->name)">
    <x-slot:actions>
        @if($platformMode)
            <a href="{{ route('saas.institutions') }}" class="kade-btn kade-btn-primary">Open an institution</a>
        @endif
    </x-slot:actions>
</x-page-head>

@if($platformMode)
    <div class="notice notice-info">Choose an institution from the top bar to see its plan, usage and invoices.</div>
@else

@if($openInvoice)
    <div class="notice {{ $openInvoice->status === 'Overdue' ? 'notice-danger' : 'notice-warning' }}">
        <span class="flex-1 min-w-[220px]">
            <strong>Invoice {{ $openInvoice->invoice_no }}: TZS {{ number_format($openInvoice->amount) }}</strong>, due {{ $openInvoice->due_date?->format('d M Y') }}.
            {{ $openInvoice->subscription_id === $subscription?->id ? 'Paying it renews your plan.' : 'The new plan starts when it is paid.' }}
            @if($waiting->has($openInvoice->id))
                A payment request is waiting on {{ $waiting[$openInvoice->id]->phone }}.
            @endif
        </span>
        @if($waiting->has($openInvoice->id))
            <form method="POST" action="{{ route('billing.invoice.check', $openInvoice) }}">
                @csrf
                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">I have paid, check</button>
            </form>
        @endif
        @if($canPayByPhone)
            <button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('pay-invoice')"><i class="ph ph-device-mobile"></i> Pay by phone</button>
        @endif
    </div>
@endif

@if($openInvoice && $canPayByPhone)
    <x-modal id="pay-invoice" title="Pay invoice {{ $openInvoice->invoice_no }}">
        <form method="POST" action="{{ route('billing.invoice.pay', $openInvoice) }}" class="space-y-4">
            @csrf
            <p class="text-sm text-gray-600">We send a request for <strong>TZS {{ number_format($openInvoice->amount) }}</strong> to this phone. Enter your PIN there to finish.</p>
            <x-field label="Phone that will pay" name="phone" :error="$errors->first('phone')">
                <x-form.input type="tel" name="phone" id="phone" value="{{ old('phone', auth()->user()->phone ?: $institution->phone) }}" placeholder="0712 345 678" required />
            </x-field>
            <div class="flex justify-end gap-2">
                <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('pay-invoice')">Cancel</button>
                <button type="submit" class="kade-btn kade-btn-primary">Send request</button>
            </div>
        </form>
    </x-modal>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
    <div class="card p-5">
        <p class="text-sm font-medium text-gray-500">Current plan</p>
        @if($plan)
            <div class="flex items-center gap-2">
                <p class="text-xl font-semibold">{{ $plan->name }}</p>
                <span class="badge {{ $subscription->isLapsed() ? 'badge-red' : ($subscription->status === 'Trial' || $subscription->isInGrace() ? 'badge-amber' : 'badge-green') }}">
                    {{ $subscription->isLapsed() ? 'Ended' : ($subscription->isInGrace() ? 'Payment due' : $subscription->status) }}
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">
                {{ $subscription->price_per_month > 0 ? 'TZS '.number_format($subscription->price_per_month).' a month, billed '.($subscription->billing_months === 12 ? 'yearly' : 'monthly') : 'Free' }}
            </p>
            @if($ends = $subscription->status === 'Trial' ? $subscription->trial_ends_at : $subscription->end_date)
                <p class="text-sm mt-3">{{ $subscription->status === 'Trial' ? 'Trial ends' : 'Paid until' }} <strong>{{ $ends->format('d M Y') }}</strong></p>
            @endif
            @if($subscription->status === 'Active' && $subscription->end_date && ! $openInvoice)
                <form method="POST" action="{{ route('billing.invoice') }}" class="mt-3">
                    @csrf
                    <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Renew early</button>
                </form>
            @endif
        @else
            <p class="text-sm text-gray-500">No plan yet. Choose one below.</p>
        @endif
    </div>

    <div class="card lg:col-span-2 p-5">
        <p class="text-sm font-medium text-gray-500 mb-3">Usage</p>
        <div class="space-y-3">
            @foreach($usage as $u)
                @php $limited = $u['limit'] < 999999; @endphp
                <div>
                    <div class="flex justify-between text-sm">
                        <span>{{ $u['label'] }}</span>
                        <span class="text-gray-500">{{ number_format($u['used']) }}{{ $limited ? ' of '.number_format($u['limit']) : '' }}</span>
                    </div>
                    @if($limited)
                        <div class="progress mt-1.5">
                            <div class="progress-fill {{ $u['pct'] >= 100 ? '!bg-red-600' : ($u['pct'] >= 80 ? 'gold' : 'brand') }}" style="width: {{ min(100, $u['pct']) }}%"></div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>

<div id="choose-plan" x-data="{ yearly: {{ $subscription?->billing_months === 12 ? 'true' : 'false' }} }" class="mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <h2 class="font-semibold">Choose a Plan</h2>
        <div class="kade-tabs" role="group" aria-label="Billing period">
            <button type="button" class="kade-tab" :class="!yearly && 'active'" @click="yearly = false">Monthly</button>
            <button type="button" class="kade-tab" :class="yearly && 'active'" @click="yearly = true">Yearly</button>
        </div>
    </div>
    <div class="grid sm:grid-cols-2 {{ $plans->where('monthly_price', '>', 0)->count() === 3 && $plan?->code !== 'TRIAL' ? 'xl:grid-cols-3' : 'xl:grid-cols-4' }} gap-4">
        @foreach($plans as $p)
            @php
                $isCurrent = $subscription?->plan_id === $p->id;
                $yearlyPrice = $p->monthly_price * (1 - $p->annual_discount_pct / 100);
            @endphp
            @continue($p->code === 'TRIAL' && ! $isCurrent)
            <div class="card plan-tier {{ $isCurrent ? 'plan-tier-current' : '' }} p-5 flex flex-col">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-semibold">{{ $p->name }}</h3>
                    @if($isCurrent)<span class="badge badge-brand">Current</span>@endif
                </div>
                @if($p->monthly_price > 0)
                    <p class="mt-2"><span class="text-2xl font-semibold" x-text="yearly ? '{{ number_format($yearlyPrice) }}' : '{{ number_format($p->monthly_price) }}'">{{ number_format($p->monthly_price) }}</span>
                        <span class="text-sm text-gray-500">TZS a month</span></p>
                    <p class="text-xs text-gray-500 min-h-4" x-text="yearly ? 'TZS {{ number_format($yearlyPrice * 12) }} a year{{ $p->annual_discount_pct > 0 ? ', '.(float) $p->annual_discount_pct.'% less' : '' }}' : ''"></p>
                @else
                    <p class="text-2xl font-semibold mt-2">Free</p>
                @endif
                <ul class="text-sm mt-4 space-y-1.5 flex-1">
                    @foreach(\App\Models\Plan::LIMITS as $key => $label)
                        <li><strong>{{ $limitText($p->limit($key)) }}</strong> {{ strtolower($label) }}</li>
                    @endforeach
                    @foreach(\App\Models\Plan::featureLabels() as $key => $label)
                        <li class="flex items-center gap-2 {{ $p->isFeatureEnabled($key) ? '' : 'text-gray-400' }}">
                            <i class="ph {{ $p->isFeatureEnabled($key) ? 'ph-check text-green-600' : 'ph-minus' }} w-3.5 text-xs" aria-hidden="true"></i>
                            {{ $label }}@unless($p->isFeatureEnabled($key))<span class="sr-only"> not included</span>@endunless
                        </li>
                    @endforeach
                </ul>
                @if($p->code !== 'TRIAL')
                    <form method="POST" action="{{ route('billing.plan') }}" class="mt-5">
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $p->id }}">
                        <input type="hidden" name="billing_months" :value="yearly ? 12 : 1" value="1">
                        <button type="submit" class="kade-btn {{ $isCurrent ? 'kade-btn-outline' : 'kade-btn-primary' }} w-full"
                            @if($isCurrent && ! $subscription->isLapsed()) :disabled="{{ $subscription->billing_months === 12 ? 'yearly' : '!yearly' }}" @endif>
                            {{ $isCurrent ? 'Change billing period' : 'Choose '.$p->name }}
                        </button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</div>

<x-data-card title="Invoices">
    <table class="kade-table">
        <thead>
            <tr><th>Invoice</th><th>For</th><th class="text-right">Amount (TZS)</th><th>Issued</th><th>Due</th><th>Status</th><th class="no-print"></th></tr>
        </thead>
        <tbody>
            @forelse($invoices as $inv)
                <tr>
                    <td class="font-semibold">{{ $inv->invoice_no }}</td>
                    <td>{{ $inv->notes ?: \Carbon\Carbon::createFromFormat('!Y-m', $inv->billing_period)->format('M Y') }}</td>
                    <td class="text-right">{{ number_format($inv->amount, 2) }}</td>
                    <td class="whitespace-nowrap">{{ $inv->issued_at->format('d M Y') }}</td>
                    <td class="whitespace-nowrap">{{ $inv->due_date?->format('d M Y') ?? '—' }}</td>
                    <td><span class="badge badge-{{ $statusTone[$inv->status] ?? 'gray' }}">{{ $inv->status }}</span>
                        @if($inv->payment_method)<span class="text-xs text-gray-500">{{ $inv->payment_method }}</span>@endif</td>
                    <td class="no-print">
                        @if(in_array($inv->status, ['Pending', 'Overdue']))
                            @can('platform.manage')
                                <form method="POST" action="{{ route('billing.invoice.paid', $inv->id) }}" class="flex items-center gap-2 justify-end">
                                    @csrf
                                    <x-form.select name="payment_method" class="!py-1 !text-xs" aria-label="Payment method">
                                        @foreach(['Bank Transfer', 'Mobile Money', 'Cash', 'Card'] as $method)
                                            <option>{{ $method }}</option>
                                        @endforeach
                                    </x-form.select>
                                    <button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Mark paid</button>
                                </form>
                            @endcan
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center !py-8 text-gray-500">No invoices yet. One is created when you choose a paid plan.</td></tr>
            @endforelse
        </tbody>
    </table>
</x-data-card>
@endif
@endsection
