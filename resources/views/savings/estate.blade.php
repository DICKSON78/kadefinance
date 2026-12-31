@extends('layouts.app')

@section('title', 'Estate of '.$client->full_name.' - FedhaDesk')

@section('content')
@php
    $shares100 = round((float) $heirs->sum('heir_share'), 2) === 100.0;
    $inDeposits = (float) $fixed->sum('principal_amount') + (float) $recurring->sum('balance');
    $all = (float) $accounts->sum('pays');
@endphp
<x-page-head icon="ph-flower-lotus" title="Estate of {{ $client->full_name }}" subtitle="What the client left with us, and who gets it" :backUrl="route('clients.show', $client)">
    <x-slot:actions>
        @if(! $client->estate_letter_no && auth()->user()->can('savings.waive'))<form method="POST" action="{{ route('savings.estate.undo', $client) }}" data-confirm="Was the death written on the wrong client? A second person has to agree.">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i> Written by mistake</button></form>@endif
    </x-slot:actions>
</x-page-head>
<x-hero :of="$client" :title="$client->full_name" over="Died on {{ $client->died_on->format('d M Y') }}" :status="$accounts->isEmpty() && $inDeposits == 0 ? 'Paid out' : 'Open'" :tone="$accounts->isEmpty() && $inDeposits == 0 ? 'green' : 'amber'"
    :facts="[['ph-hash', $client->client_no], ['ph-certificate', 'Certificate '.$client->death_certificate_no], ['ph-scales', $client->estate_letter_no ? 'Letter '.$client->estate_letter_no : null]]" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-piggy-bank" label="In savings" value="TZS {{ number_format($all) }}" hint2="With interest up to yesterday" />
    <x-stat-card icon="ph-lock-simple" label="In deposits" value="TZS {{ number_format($inDeposits) }}" :hint2="$inDeposits > 0 ? 'Gather them first' : 'None are open'" />
    <x-stat-card icon="ph-hand-coins" label="Owes on loans" value="TZS {{ number_format($owes) }}" :hint2="$owes > 0 ? 'Paid before the heirs' : 'Owes nothing'" />
    <x-stat-card icon="ph-users-three" label="Heirs" value="{{ number_format($heirs->count()) }}" hint2="Together {{ (float) $heirs->sum('heir_share') }}%" />
</div>

@if($inDeposits > 0)<section class="card mb-4 p-5 flex flex-wrap items-center justify-between gap-4"><div><h2 class="font-semibold">Deposits still run</h2><p class="text-sm text-gray-600">{{ $fixed->concat($recurring)->pluck('deposit_no')->implode(', ') }}. They end by their own rules, and the money goes to the savings account.</p></div>
    @can('savings.transact')<form method="POST" action="{{ route('savings.estate.gather', $client) }}" data-confirm="End the deposits and put the money in the savings account?">@csrf<button type="submit" class="kade-btn kade-btn-primary">Gather the deposits</button></form>@endcan</section>@endif
@if($owes > 0)<div class="notice notice-info mb-4"><i class="ph ph-hand-coins"></i><span>The client owes TZS {{ number_format($owes) }} on {{ $loans->pluck('loan_no')->implode(', ') }}. Pay it from the savings, or with the loan insurance, before the heirs are paid.</span></div>@endif
@if($shares->isNotEmpty())<div class="notice notice-info mb-4"><i class="ph ph-chart-pie-slice"></i><span>The client also has shares. <a class="font-semibold underline" href="{{ route('savings.shares.show', $shares->first()) }}">Give them back into the savings</a> first.</span></div>@endif

<div class="grid lg:grid-cols-2 gap-4 items-start">
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Heirs</h2><a href="{{ route('clients.show', $client) }}#profile" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-pencil-simple"></i> Change</a></div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Name</th><th>ID and phone</th><th class="text-right">Share</th></tr></thead><tbody>
            @forelse($heirs as $heir)<tr><td><strong>{{ $heir->full_name }}</strong><span class="block text-xs text-gray-600">{{ $heir->relationship }}</span></td><td>{{ implode(', ', array_filter([$heir->id_number, $heir->phone])) ?: '—' }}</td><td class="text-right tabular-nums font-semibold">{{ $heir->heir_share }}%</td></tr>
            @empty<tr><td colspan="3"><x-empty icon="ph-users-three" title="No heirs written" subtitle="Write them in the family of the client, with the share of each." /></td></tr>@endforelse
        </tbody></table></div>
        @if($heirs->isNotEmpty() && ! $shares100)<p class="px-5 py-3 text-sm text-red-700">The shares must come to 100%.</p>@endif
    </section>
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Savings accounts</h2></div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Account</th><th class="text-right">Balance</th><th class="text-right">Heirs get</th><th></th></tr></thead><tbody>
            @forelse($accounts as $row)<tr><td><a class="font-semibold text-[#4E5186] hover:underline" href="{{ route('savings.show', $row['account']) }}">{{ $row['account']->account_no }}</a><span class="block text-xs text-gray-600">{{ $row['account']->product?->name }}</span></td><td class="text-right tabular-nums">{{ number_format($row['account']->balance) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['pays']) }}</td>
                <td class="text-right">@if($row['pays'] > 0 && ! in_array($row['account']->kind, ['joint', 'group'], true) && $shares100 && $owes <= 0 && auth()->user()->can('savings.transact'))<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="openModal('pay{{ $row['account']->id }}')">Pay heirs</button>@endif</td></tr>
            @empty<tr><td colspan="4"><x-empty icon="ph-check-circle" title="Nothing is left here" /></td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>

@if($shares100 && $owes <= 0 && auth()->user()->can('savings.transact'))
    @foreach($accounts->where('pays', '>', 0)->reject(fn ($row) => in_array($row['account']->kind, ['joint', 'group'], true)) as $row)
        <x-modal id="pay{{ $row['account']->id }}" size="lg" icon="ph-hand-coins" title="Pay the heirs" subtitle="{{ $row['account']->account_no }}, TZS {{ number_format($row['pays']) }}. A second person has to agree">
            <form method="POST" action="{{ route('savings.estate.pay', [$client, $row['account']]) }}" class="space-y-4">@csrf
                <x-field label="Number of the letter of administration" name="estate_letter_no" hint="From the court, or the decision of the family that it approved" required><x-form.input id="letter{{ $row['account']->id }}" name="estate_letter_no" maxlength="100" value="{{ $client->estate_letter_no }}" required /></x-field>
                @foreach($heirs as $heir)
                    <div x-data="{ way: 'Cash' }" class="rounded-2xl bg-[#F4F6FD] p-4 grid sm:grid-cols-[1fr_10rem_1fr] gap-3 items-end">
                        <div><strong class="text-sm">{{ $heir->full_name }}</strong><span class="block text-sm text-gray-600">About TZS {{ number_format(round($row['pays'] * $heir->heir_share / 100)) }}, {{ $heir->heir_share }}%</span></div>
                        <label class="text-xs text-gray-600">Paid in<select class="kade-input mt-1" name="ways[{{ $heir->id }}][method]" x-model="way"><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></select></label>
                        <template x-if="way !== 'Cash'"><label class="text-xs text-gray-600">Reference<input class="kade-input mt-1" name="ways[{{ $heir->id }}][reference]" maxlength="100" required></label></template>
                    </div>
                @endforeach
                @include('insurer._buttons', ['modal' => 'pay'.$row['account']->id, 'label' => 'Pay the heirs'])
            </form>
        </x-modal>
    @endforeach
@endif
@endsection
