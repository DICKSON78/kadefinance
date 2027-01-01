@extends('layouts.app')
@section('title', 'Suppliers - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Suppliers" subtitle="Everybody the office buys from, with their tax numbers and where they are paid"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newSupplier')"><i class="ph ph-plus"></i> Add supplier</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-storefront', 'Suppliers', number_format($active), $total - $active > 0 ? ($total - $active).' no longer used' : 'All of them in use'],
    ['ph-file-text', 'We owe them', Money::short($owed->sum()), $late > 0 ? Money::short($late).' is past its day' : 'Nothing is late'],
    ['ph-hand-coins', 'Paid this year', Money::short($paid), 'Bills and expenses'],
    ['ph-identification-card', 'Without a TIN', number_format($noTin), $noTin ? 'TRA asks for it on returns' : 'Every one has a TIN'],
]" />
<x-data-card :rows="$suppliers" title="All suppliers" :count="$suppliers->total()"><table class="kade-table"><thead><tr><th data-mark="ph-storefront">Supplier</th><th>Sells</th><th>TIN</th><th>Tax kept back</th><th>Paid at</th><th class="text-right">We owe (TZS)</th></tr></thead><tbody>
    @forelse($suppliers as $supplier)<tr><td class="whitespace-nowrap"><a class="font-medium hover:underline" href="{{ route('accounting.suppliers.show', $supplier) }}">{{ $supplier->name }}</a>@unless($supplier->is_active) <span class="badge badge-gray">Stopped</span>@endunless @if($supplier->for_loans)<span class="badge badge-gray">Sells to borrowers</span>@endif<span class="block text-xs text-gray-600">{{ $supplier->phone }}</span></td>
        <td>{{ $supplier->sells ?? '—' }}</td><td class="whitespace-nowrap">{{ $supplier->tin ?? '—' }}</td><td>{{ $supplier->withholding ? \App\Services\Taxes::KINDS[$supplier->withholding][0] : '—' }}</td><td>{{ $supplier->placeName() }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($owed[$supplier->id] ?? 0) }}</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-storefront" title="No suppliers yet" subtitle="Add one here, or record a bill and its supplier is added by itself." /></td></tr>@endforelse
</tbody></table></x-data-card>
@if($suppliers->hasPages())<div class="mt-4">{{ $suppliers->links() }}</div>@endif
<x-modal id="newSupplier" size="lg" icon="ph-storefront" title="New supplier"><form method="POST" action="{{ route('accounting.suppliers.store') }}" class="space-y-4">@csrf @include('accounting._supplier_fields', ['supplier' => null]) @include('insurer._buttons', ['modal' => 'newSupplier', 'label' => 'Save'])</form></x-modal>
@if($errors->any())@push('scripts')<script>openModal('newSupplier')</script>@endpush @endif
@endsection
