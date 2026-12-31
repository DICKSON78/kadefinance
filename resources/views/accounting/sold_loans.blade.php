@extends('layouts.app')

@section('title', 'Sold loans - FedhaDesk')

@section('content')
@php use App\Models\LoanTransfer; use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Sold loans" subtitle="Running loans sold to investors. Borrowers go on paying us, and each payment is shared with the investor">
    <x-slot:actions>@can('loans.sell')<a href="{{ route('accounting.sold_loans.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-swap"></i> Sell loans</a>@endcan</x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-swap" label="Sold and running" :value="number_format($running)" :hint2="$waiting ? $waiting.' agreed for a later day' : 'Nothing agreed for later'" />
    <x-stat-card icon="ph-users-three" label="Investors' money with borrowers" :value="Money::short($withBorrowers)" hint2="Principal still to come back" />
    <x-stat-card icon="ph-hand-coins" label="Sold for" :value="Money::short($price)" hint2="Price of all sales so far" />
    <x-stat-card :icon="$gain < 0 ? 'ph-trend-down' : 'ph-trend-up'" :label="$gain < 0 ? 'Lost on sales' : 'Gained on sales'" :value="Money::short(abs($gain))" hint2="Price against the principal" />
</div>

<section class="card"><x-list-tools :rows="$transfers" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-swap">Loan</th><th>Borrower</th><th>Investor</th><th class="text-right">Part</th><th>Day of sale</th><th class="text-right">Principal</th><th class="text-right">Price</th><th>State</th><th></th></tr></thead>
    <tbody>@forelse($transfers as $transfer)
        <tr>
            <td>@if($transfer->loan)<a href="{{ route('loans.show', $transfer->loan) }}" class="font-medium text-[#4E5186] hover:underline">{{ $transfer->loan->loan_no }}</a>@else — @endif</td>
            <td><x-person :of="$transfer->loan?->client" /></td>
            <td><a href="{{ route('accounting.partners.show', $transfer->partner) }}" class="hover:underline">{{ $transfer->partner->name }}</a></td>
            <td class="text-right tabular-nums">{{ $transfer->share_percent }}%</td><td>{{ $transfer->sells_on->format('d M Y') }}</td>
            <td class="text-right tabular-nums">{{ $transfer->principal === null ? '—' : number_format($transfer->principal) }}</td>
            <td class="text-right tabular-nums">{{ $transfer->price === null ? $transfer->price_percent.'%' : number_format($transfer->price) }}</td>
            <td><span class="badge badge-{{ LoanTransfer::NAMES[$transfer->status][1] }}">{{ LoanTransfer::NAMES[$transfer->status][0] }}</span>@if($transfer->returns_on)<span class="block text-xs text-gray-600 mt-1">{{ $transfer->returns_on->format('d M Y') }}{{ $transfer->return_price === null ? '' : ', TZS '.number_format($transfer->return_price) }}</span>@endif @if($transfer->note)<span class="block text-xs text-gray-600 mt-1 max-w-64 whitespace-normal">{{ $transfer->note }}</span>@endif</td>
            <td class="text-right">@can('loans.sell')
                @if($transfer->status === LoanTransfer::SOLD && in_array($transfer->loan?->status, ['Disbursed', 'Active'], true))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#back form').action = @js(route('accounting.sold_loans.back', $transfer)); openModal('back')">Buy back</button>
                @elseif(in_array($transfer->status, [LoanTransfer::WAITING, LoanTransfer::RETURNING], true))<form method="POST" action="{{ route('accounting.sold_loans.call_off', $transfer) }}" data-confirm="Call this off?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Call off</button></form>@endif
            @endcan</td>
        </tr>
    @empty<tr><td colspan="9"><x-empty icon="ph-swap" title="No loan was sold yet" subtitle="Sell running loans to an investor to get money for new ones." /></td></tr>@endforelse</tbody>
</table></div>
@if($transfers->hasPages())<div class="px-5 py-4">{{ $transfers->links() }}</div>@endif</section>

@can('loans.sell')<x-modal id="back" icon="ph-arrow-u-up-left" title="Buy the loan back"><form method="POST" action="" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Day" name="returns_on" required hint="On a later day it comes back by itself"><x-form.input type="date" id="returns_on" name="returns_on" min="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Price (%)" name="return_price_percent" required hint="Of the principal that is still owed"><x-form.input type="number" id="return_price_percent" name="return_price_percent" min="0.001" max="200" step="0.001" value="100" required /></x-field>
    </div>
    @include('insurer._buttons', ['modal' => 'back', 'label' => 'Buy back'])</form></x-modal>@endcan
@endsection
