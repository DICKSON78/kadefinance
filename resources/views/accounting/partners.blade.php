@extends('layouts.app')

@section('title', 'Lending partners - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Lending partners" subtitle="Others who put money into our loans and get their part of what comes back">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('partner')"><i class="ph ph-plus"></i> Add partner</button></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-handshake" label="Partners" :value="number_format($partners->count())" hint2="They lend together with us" />
    <x-stat-card icon="ph-money-wavy" label="Shared loans running" :value="number_format($partners->sum(fn ($row) => $row['partner']->running))" hint2="Paid out and not finished" />
    <x-stat-card icon="ph-users-three" label="Their money with borrowers" :value="Money::short($partners->sum('outstanding'))" hint2="Still to come back" />
    <x-stat-card icon="ph-scales" label="Owed to them now" :value="Money::short($partners->sum(fn ($row) => max(0, $row['balance'])))" hint2="Collected, not handed over" />
</div>

<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Partner</th><th class="text-right">Its part</th><th class="text-right">Loans running</th><th class="text-right">With borrowers</th><th class="text-right">We owe it</th><th></th></tr></thead>
    <tbody>
        @forelse($partners as $row)
            <tr><td><a href="{{ route('accounting.partners.show', $row['partner']) }}" class="font-medium text-[#4E5186] hover:underline">{{ $row['partner']->name }}</a>@unless($row['partner']->is_active) <span class="badge badge-gray">Stopped</span>@endunless</td>
                <td class="text-right tabular-nums">{{ (float) $row['partner']->share_percent }}%</td><td class="text-right tabular-nums">{{ $row['partner']->running }}</td><td class="text-right tabular-nums">{{ number_format($row['outstanding']) }}</td>
                <td class="text-right tabular-nums font-semibold">{{ $row['balance'] < 0 ? 'It owes '.number_format(-$row['balance']) : number_format($row['balance']) }}</td>
                <td class="text-right"><a href="{{ route('accounting.partners.show', $row['partner']) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
        @empty
            <tr><td colspan="6"><x-empty icon="ph-handshake" title="No lending partners yet" subtitle="Add a bank or fund that lends together with you, then choose it when a loan is paid out." /></td></tr>
        @endforelse
    </tbody>
</table></div></section>

<x-modal id="partner" icon="ph-handshake" title="Add lending partner"><form method="POST" action="{{ route('accounting.partners.store') }}" class="space-y-4">@csrf @include('accounting._partner_fields', ['partner' => null])
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('partner')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Add partner</button></div></form></x-modal>
@endsection
