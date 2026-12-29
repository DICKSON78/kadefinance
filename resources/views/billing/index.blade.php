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

@php
    $isTrial = $subscription?->status === 'Trial';
    $ends = $isTrial ? $subscription->trial_ends_at : $subscription?->end_date;
    $began = $isTrial ? $subscription->start_date : $ends?->copy()->subMonthsNoOverflow($subscription->billing_months ?: 1);
    $left = $ends ? (int) today()->diffInDays($ends, false) : null;
    $length = $ends && $began ? max(1, (int) $began->diffInDays($ends)) : 1;
    $state = ! $subscription ? null : ($subscription->isLapsed() ? ['Ended', 'red'] : ($subscription->isInGrace() ? ['Payment due', 'amber'] : [$subscription->status, $isTrial ? 'amber' : 'green']));
    $icons = ['clients' => 'ph-users-three', 'branches' => 'ph-buildings', 'users' => 'ph-user-circle-gear', 'savings' => 'ph-piggy-bank', 'activeLoans' => 'ph-hand-coins'];
    $shown = $plans->reject(fn ($one) => $one->code === 'TRIAL' && $subscription?->plan_id !== $one->id)->values();
    $features = \App\Models\Plan::featureLabels();
    // What every plan has is said once; each card says only what sets it apart.
    $everywhere = collect($features)->filter(fn ($label, $key) => $shown->every(fn ($one) => $one->isFeatureEnabled($key)));
    $apart = collect($features)->diffKeys($everywhere);
@endphp
<section class="bill-top">
    <div class="bill-plan">
        <div class="flex items-center justify-between gap-3"><p class="text-sm text-gray-600">Your plan</p>@if($state)<span class="badge badge-{{ $state[1] }}">{{ $state[0] }}</span>@endif</div>
        @if($plan)
            <h2>{{ $plan->name }}</h2>
            <p class="bill-price">@if($subscription->price_per_month > 0)<strong>{{ number_format($subscription->price_per_month) }}</strong> TZS a month, billed {{ $subscription->billing_months === 12 ? 'yearly' : 'monthly' }}@else<strong>Free</strong>@endif</p>
            @if($ends)
                <div class="mt-auto pt-4"><div class="flex justify-between gap-3 text-sm mb-1.5"><span>{{ $isTrial ? 'Trial ends' : 'Paid until' }} <strong>{{ $ends->format('d M Y') }}</strong></span><span class="text-gray-600">{{ $left > 1 ? number_format($left).' days left' : ($left === 1 ? 'One day left' : ($left === 0 ? 'Last day' : 'Ended')) }}</span></div>
                    <div class="bill-bar"><i style="width:{{ max(0, min(100, round($left / $length * 100))) }}%"></i></div></div>
            @else<p class="mt-auto pt-4 text-sm text-gray-600">Since {{ $subscription->start_date?->format('d M Y') }}, with no end date.</p>@endif
        @else<h2>No plan yet</h2><p class="bill-price">Choose one below to begin.</p>@endif
        <div class="flex flex-wrap gap-2 mt-4"><a href="#choose-plan" class="kade-btn kade-btn-primary kade-btn-sm">{{ $plan ? 'Change plan' : 'Choose a plan' }}</a>
            @if($subscription?->status === 'Active' && $subscription->end_date && ! $openInvoice)<form method="POST" action="{{ route('billing.invoice') }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Renew early</button></form>@endif</div>
    </div>
    <div class="bill-use">
        @foreach($usage as $key => $u)
            @php $limited = $u['limit'] < 999999; $isFull = $limited && $u['pct'] >= 80; @endphp
            <div class="bill-count {{ $isFull ? 'is-near' : '' }}"><p><i class="ph-fill {{ $icons[$key] ?? 'ph-circle' }}"></i> {{ $u['label'] }}</p>
                <p class="bill-number">{{ number_format($u['used']) }}@if($limited)<span> of {{ number_format($u['limit']) }}</span>@endif</p>
                @if($limited)<div class="bill-bar"><i style="width:{{ min(100, $u['used'] ? max(2, $u['pct']) : 0) }}%"></i></div><small>{{ $u['pct'] >= 100 ? 'Full. Move to a larger plan to add more.' : ($isFull ? 'Nearly full, '.number_format($u['limit'] - $u['used']).' left' : number_format($u['limit'] - $u['used']).' left') }}</small>@else<small>No limit</small>@endif</div>
        @endforeach
    </div>
</section>

<section id="choose-plan" class="bill-plans" x-data="{ yearly: {{ $subscription?->billing_months === 12 ? 'true' : 'false' }} }">
    <header><div><h2>Plans</h2><p>Change whenever you want. Your records stay as they are.</p></div>
        <div class="bill-switch" role="group" aria-label="Billing period"><button type="button" :class="! yearly && 'is-on'" :aria-pressed="! yearly" @click="yearly = false">Monthly</button><button type="button" :class="yearly && 'is-on'" :aria-pressed="yearly" @click="yearly = true">Yearly @if($most = (float) $shown->max('annual_discount_pct'))<span>up to {{ $most }}% less</span>@endif</button></div></header>
    <div class="bill-tiers" style="--tiers:{{ $shown->count() }}">
        @foreach($shown as $p)
            @php $isCurrent = $subscription?->plan_id === $p->id; $yearlyPrice = $p->monthly_price * (1 - $p->annual_discount_pct / 100); @endphp
            <div class="bill-tier {{ $isCurrent ? 'is-current' : '' }}">
                <div class="flex items-center justify-between gap-2"><h3>{{ $p->name }}</h3>@if($isCurrent)<span class="badge badge-brand">Current</span>@endif</div>
                @if($p->monthly_price > 0)
                    <p class="bill-cost"><strong x-text="yearly ? '{{ number_format($yearlyPrice) }}' : '{{ number_format($p->monthly_price) }}'">{{ number_format($p->monthly_price) }}</strong> TZS a month</p>
                    <p class="bill-note" x-text="yearly ? 'TZS {{ number_format($yearlyPrice * 12) }} once a year{{ $p->annual_discount_pct > 0 ? ', '.(float) $p->annual_discount_pct.'% less' : '' }}' : 'Billed each month'">Billed each month</p>
                @else<p class="bill-cost"><strong>Free</strong></p><p class="bill-note">To try it out</p>@endif
                <dl>@foreach(\App\Models\Plan::LIMITS as $key => $label)<div><dt>{{ $label }}</dt><dd>{{ $limitText($p->limit($key)) }}</dd></div>@endforeach
                    @foreach($apart as $key => $label)<div class="{{ $p->isFeatureEnabled($key) ? '' : 'is-out' }}"><dt>{{ $label }}</dt><dd>@if($p->isFeatureEnabled($key))<i class="ph ph-check" aria-hidden="true"></i><span class="sr-only">Included</span>@else<i class="ph ph-minus" aria-hidden="true"></i><span class="sr-only">Not included</span>@endif</dd></div>@endforeach</dl>
                @if($p->code !== 'TRIAL')
                    <form method="POST" action="{{ route('billing.plan') }}" class="mt-auto pt-4">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><input type="hidden" name="billing_months" :value="yearly ? 12 : 1" value="1">
                        @if($isCurrent && ! $subscription->isLapsed())<button type="submit" class="kade-btn kade-btn-outline w-full" :disabled="{{ $subscription->billing_months === 12 ? 'yearly' : '! yearly' }}" x-text="{{ $subscription->billing_months === 12 ? 'yearly' : '! yearly' }} ? 'This is your plan' : (yearly ? 'Pay yearly instead' : 'Pay monthly instead')">This is your plan</button>
                        @else<button type="submit" class="kade-btn kade-btn-primary w-full">{{ $isCurrent ? 'Start it again' : 'Choose '.$p->name }}</button>@endif</form>
                @endif
            </div>
        @endforeach
    </div>
    @if($everywhere->isNotEmpty())<p class="bill-all"><strong>In every plan</strong>@foreach($everywhere as $label)<span><i class="ph ph-check"></i> {{ $label }}</span>@endforeach</p>@endif
</section>

<x-data-card title="Invoices">
    @if($invoices->isEmpty())<x-empty icon="ph-receipt" title="No invoices yet" subtitle="One is made when you choose a paid plan." />
    @else<table class="kade-table">
        <thead>
            <tr><th>Invoice</th><th>For</th><th class="text-right">Amount (TZS)</th><th>Issued</th><th>Due</th><th>Status</th><th class="no-print"></th></tr>
        </thead>
        <tbody>
            @foreach($invoices as $inv)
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
            @endforeach
        </tbody>
    </table>@endif
</x-data-card>
@endif
@endsection
