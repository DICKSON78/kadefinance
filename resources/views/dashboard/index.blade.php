@extends('layouts.app')
@section('title', 'Dashboard - FedhaDesk')
@section('content')
@php
    $months = fn ($values) => $values->keys()->map(fn ($month) => \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('M'));
@endphp
<x-dashboard title="Dashboard" :subtitle="($institution?->name ?? 'All institutions').', every app in one place'">
    <x-slot:figures>@foreach($headlines as $figure)<x-stat-card :icon="$figure['icon']" :label="$figure['label']" :value="$figure['value']" :hint2="$figure['hint']" :href="$figure['href']" />@endforeach</x-slot:figures>

    @if($lending || $result)<div class="grid {{ $lending && $result ? 'lg:grid-cols-2' : '' }} gap-4">
        @if($lending)<section class="card p-5"><h2 class="font-semibold">Lent and collected</h2><p class="text-sm text-gray-600">Last 6 months</p><x-chart class="h-56 mt-3" title="Money lent and collected per month" :labels="$months($lending['lent'])" :sets="[['values' => $lending['lent'], 'color' => '#6E72A8', 'label' => 'Lent'], ['values' => $lending['collected'], 'color' => '#F69872', 'label' => 'Collected']]" /></section>@endif
        @if($result)<section class="card p-5"><h2 class="font-semibold">Income and expenses</h2><p class="text-sm text-gray-600">Last 6 months</p><x-chart class="h-56 mt-3" title="Income and expenses per month" :labels="$months($result['income'])" :sets="[['values' => $result['income'], 'color' => '#2F5D5B', 'label' => 'Income'], ['values' => $result['expenses'], 'color' => '#FCC077', 'label' => 'Expenses']]" /></section>@endif
    </div>@endif

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">@foreach($cards as $app)
        <section class="card dash-app"><a href="{{ $app['url'] }}" class="dash-app-name"><span class="app-mark app-mark-sm" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}"></i></span><h2>{{ $app['name'] }}</h2><i class="ph ph-arrow-right"></i></a>
            @if($app['figures'])<dl>@foreach($app['figures'] as $figure)<div><dt>{{ $figure['label'] }}</dt><dd><a href="{{ $figure['href'] }}" title="{{ $figure['hint'] }}">{{ $figure['value'] }}</a></dd></div>@endforeach</dl>@else<p class="text-sm text-gray-600">{{ $app['tagline'] }}</p>@endif</section>
    @endforeach</div>

    <x-slot:rail>
        <section class="card p-4"><h2 class="font-semibold mb-3">Waiting for you</h2><div class="space-y-2">@forelse($waiting as $item)<a href="{{ $item['url'] }}" class="soft-row"><span class="min-w-0"><span class="block">{{ $item['title'] }}</span><span class="block text-xs font-normal text-gray-600">{{ $item['body'] }}</span></span><i class="ph ph-caret-right text-xs text-gray-600"></i></a>@empty<p class="text-sm text-gray-600">Nothing waits.</p>@endforelse</div></section>
        <x-start-card :items="array_filter([
            isset($cards['mfi']) ? ['Register a borrower', route('clients.create'), 'clients.manage'] : null, isset($cards['mfi']) ? ['New loan application', route('loans.create'), 'loans.apply'] : null, isset($cards['mfi']) ? ['Receive a repayment', route('loans.active'), 'loans.repay'] : null,
            isset($cards['insurer']) ? ['New quotation', route('ins.policies.create'), 'ins.underwrite'] : null, isset($cards['insurer']) ? ['Report a claim', route('ins.claims.create'), 'ins.claims'] : null, isset($cards['insurer']) ? ['Receive premium', route('ins.premium'), 'ins.cash'] : null,
            isset($cards['outreach']) ? ['Write a letter', route('letters.index'), 'letters.write'] : null, isset($cards['admin']) ? ['Add an app', route('app.store.index'), 'apps.manage'] : null,
        ])" />
    </x-slot:rail>
</x-dashboard>
@endsection
