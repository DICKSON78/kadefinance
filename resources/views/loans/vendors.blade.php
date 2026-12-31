@extends('layouts.app')
@section('title', 'Sellers of goods - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'loans'])
<x-page-head title="Sellers of goods" subtitle="Shops and dealers that we pay for what borrowers take">@can('vendors.manage')<x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newVendor')"><i class="ph ph-plus"></i> Add seller</button></x-slot:actions> @endcan </x-page-head>
<x-stat-cards :cards="[
    ['ph-storefront', 'Sellers', number_format($active), $total - $active > 0 ? ($total - $active).' no longer used' : 'All of them in use'],
    ['ph-package', 'Given as goods', Money::short($given), number_format($loans).' '.Str::plural('loan', $loans).' still running'],
    ['ph-file-text', 'Owed to sellers', Money::short($owed->sum()), $late > 0 ? Money::short($late).' is past its day' : 'Nothing is late'],
    ['ph-truck', 'Not delivered yet', number_format($notDelivered->count()), $notDelivered->isEmpty() ? 'Every borrower has the goods' : 'Loans whose goods nobody confirmed'],
]" />
<x-data-card :rows="$vendors" title="All sellers" :count="$vendors->total()"><table class="kade-table"><thead><tr><th data-mark="ph-storefront">Seller</th><th>Sells</th><th>Paid at</th><th class="text-right">Loans</th><th class="text-right">Given (TZS)</th><th class="text-right">We owe (TZS)</th><th></th></tr></thead><tbody>
    @forelse($vendors as $vendor)<tr><td class="whitespace-nowrap"><a class="font-medium hover:underline" href="{{ route('loans.vendors.show', $vendor) }}">{{ $vendor->name }}</a>@unless($vendor->is_active) <span class="badge badge-gray">Stopped</span>@endunless<span class="block text-xs text-gray-600">{{ $vendor->phone }}</span></td><td>{{ $vendor->sells ?? '—' }}</td><td>{{ $vendor->placeName() }}</td>
        <td class="text-right tabular-nums">{{ number_format($vendor->loans_count) }}</td><td class="text-right tabular-nums">{{ number_format($vendor->loans_sum_disbursed_amount ?? 0) }}</td><td class="text-right tabular-nums">{{ number_format($owed[$vendor->id] ?? 0) }}</td><td class="text-right"><x-record-actions kind="vendor" :record="$vendor" /></td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-storefront" title="No sellers yet" subtitle="Add the shops you pay, then choose them on applications for goods." /></td></tr>@endforelse
</tbody></table></x-data-card>
@if($vendors->hasPages())<div class="mt-4">{{ $vendors->links() }}</div>@endif
@if($notDelivered->isNotEmpty())
<section class="card mt-4"><div class="card-header"><h2 class="font-semibold">Goods not delivered yet</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Borrower</th><th>Seller</th><th>Goods</th><th>Paid out</th></tr></thead><tbody>
    @foreach($notDelivered as $loan)<tr><td><x-person :of="$loan->client" :sub="$loan->loan_no" :href="route('loans.show', $loan).'#details'" /></td><td>{{ $loan->vendor?->name }}</td><td>{{ $loan->goods->whereNull('delivered_on')->pluck('description')->implode(', ') }}</td><td>{{ $loan->disbursement_date->format('d M Y') }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
@can('vendors.manage')<x-modal id="newVendor" size="lg" icon="ph-storefront" title="New seller"><form method="POST" action="{{ route('loans.vendors.store') }}" class="space-y-4">@csrf @include('loans._vendor_fields', ['vendor' => null]) @include('insurer._buttons', ['modal' => 'newVendor', 'label' => 'Save'])</form></x-modal>@endcan
@endsection
