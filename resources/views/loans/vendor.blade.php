@extends('layouts.app')
@section('title', $vendor->name.' - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
<x-page-head :title="$vendor->name" subtitle="Seller of goods" back="Sellers of goods" :backUrl="route('loans.vendors')">@can('vendors.manage')<x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('editVendor')"><i class="ph ph-pencil-simple"></i> Edit</button></x-slot:actions> @endcan </x-page-head>
<x-hero icon="ph-storefront" :title="$vendor->name" :over="$vendor->sells" :status="$vendor->is_active ? 'Active' : 'Stopped'" :tone="$vendor->is_active ? 'green' : 'gray'" :facts="[['ph-phone', $vendor->phone], ['ph-user', $vendor->contact_person], ['ph-identification-card', $vendor->tin ? 'TIN '.$vendor->tin : null], ['ph-map-pin', $vendor->address], ['ph-bank', $vendor->placeName()]]" />
<x-stat-cards :cards="[
    ['ph-package', 'Loans', number_format($count), number_format($running).' still running'],
    ['ph-hand-deposit', 'Given for goods', Money::short($given), 'Before our fees'],
    ['ph-wallet', 'Borrowers still owe', Money::short($owedByBorrowers), $late ? $late.' more than 30 days late' : 'None over 30 days late'],
    ['ph-file-text', 'We owe the seller', Money::short($bills->sum(fn ($bill) => $bill->left())), $bills->isEmpty() ? 'Everything is paid' : 'First due '.$bills->first()->due_date->format('d M Y')],
]" />
<div class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">
    <div class="lg:col-span-2"><x-data-card :rows="$loans" title="Loans" :count="$loans->total()"><table class="kade-table"><thead><tr><th>Borrower</th><th>Goods</th><th class="text-right">Loan (TZS)</th><th>Delivered</th><th>Status</th></tr></thead><tbody>
        @forelse($loans as $loan)<tr><td class="whitespace-nowrap"><x-person :of="$loan->client" :sub="$loan->loan_no" :href="route('loans.show', $loan)" /></td><td>{{ $loan->goods->pluck('description')->implode(', ') }}</td><td class="text-right tabular-nums">{{ number_format($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount) }}</td>
            <td class="whitespace-nowrap">{{ $loan->goods->whereNotNull('delivered_on')->count() }} of {{ $loan->goods->count() }}</td><td><span class="badge badge-gray">{{ str_replace('_', ' ', $loan->status) }}</span></td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-package" title="No loans yet" /></td></tr>@endforelse
    </tbody></table></x-data-card>@if($loans->hasPages())<div class="mt-4">{{ $loans->links() }}</div>@endif</div>
    <x-section icon="ph-file-text" title="To be paid">
        @forelse($bills as $bill)<div class="py-3 border-b border-gray-100 last:border-0 text-sm flex justify-between gap-3"><div><p class="font-medium">TZS {{ number_format($bill->left()) }}</p><p class="text-gray-600">{{ $bill->bill_no }}, by {{ $bill->due_date->format('d M Y') }}</p></div>@if($bill->daysLate())<span class="badge badge-red self-start">{{ $bill->daysLate() }} days late</span>@endif</div>
        @empty<p class="text-sm text-gray-600">Nothing is owed to this seller.</p>@endforelse
        @if($bills->isNotEmpty() && auth()->user()->can('accounting.manage'))<a href="{{ route('accounting.bills', ['search' => $vendor->name]) }}" class="kade-btn kade-btn-outline kade-btn-sm mt-3">Pay in Supplier Bills</a>@endif
    </x-section>
</div>
@can('vendors.manage')<x-modal id="editVendor" size="lg" icon="ph-pencil-simple" title="{{ $vendor->name }}" subtitle="Applications that wait keep the account they were written with"><form method="POST" action="{{ route('loans.vendors.update', $vendor) }}" class="space-y-4">@csrf @method('PUT') @include('loans._vendor_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($vendor->is_active)> We still work with them</label>@include('insurer._buttons', ['modal' => 'editVendor', 'label' => 'Save'])</form></x-modal>@endcan
@endsection
