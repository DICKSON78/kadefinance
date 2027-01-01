@extends('layouts.app')
@section('title', $supplier->name.' - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head :title="$supplier->name" subtitle="Supplier" back="Suppliers" :backUrl="route('accounting.suppliers')"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('editSupplier')"><i class="ph ph-pencil-simple"></i> Edit</button></x-slot:actions></x-page-head>
<x-hero icon="ph-storefront" :title="$supplier->name" :over="$supplier->sells" :status="$supplier->is_active ? 'Active' : 'Stopped'" :tone="$supplier->is_active ? 'green' : 'gray'" :facts="[['ph-phone', $supplier->phone], ['ph-user', $supplier->contact_person], ['ph-identification-card', $supplier->tin ? 'TIN '.$supplier->tin : 'No TIN'], ['ph-percent', $supplier->vrn ? 'VRN '.$supplier->vrn : null], ['ph-map-pin', $supplier->address], ['ph-bank', $supplier->placeName()]]" />
<x-stat-cards :cards="[
    ['ph-wallet', 'We owe', Money::short($owed), $late ? $late.' '.Str::plural('bill', $late).' past the day' : 'Nothing is late'],
    ['ph-file-text', 'Billed', Money::short($billed), $count.' '.Str::plural('bill', $count)],
    ['ph-receipt', 'Paid at once', Money::short($spent), $times.' '.Str::plural('expense', $times)],
    ['ph-scales', 'Tax kept back', Money::short($kept), $supplier->withholding ? \App\Services\Taxes::KINDS[$supplier->withholding][0] : 'None by habit'],
]" />
<div class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">
    <div class="lg:col-span-2 space-y-4">
        <x-data-card :rows="$bills" title="Bills" :count="$bills->total()"><table class="kade-table"><thead><tr><th>Bill</th><th>For</th><th>Due</th><th class="text-right">Amount (TZS)</th><th class="text-right">Left</th></tr></thead><tbody>
            @forelse($bills as $bill)<tr class="{{ $bill->reversed_at ? 'opacity-60' : '' }}"><td class="whitespace-nowrap"><a class="font-medium hover:underline" href="{{ route('accounting.bills.show', $bill) }}">{{ $bill->bill_no }}</a><span class="block text-xs text-gray-600">{{ $bill->bill_date->format('d M Y') }}</span></td><td>{{ $bill->description }}</td><td class="whitespace-nowrap">{{ $bill->due_date->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($bill->amount) }}</td><td class="text-right tabular-nums font-semibold">{{ $bill->reversed_at ? 'Reversed' : number_format($bill->left()) }}</td></tr>
            @empty<tr><td colspan="5"><x-empty icon="ph-file-text" title="No bills yet" /></td></tr>@endforelse</tbody></table></x-data-card>
        @if($bills->hasPages())<div>{{ $bills->links() }}</div>@endif
        @if($expenses->isNotEmpty())<x-data-card title="Paid at once, the last ten"><table class="kade-table"><thead><tr><th>Date</th><th>For</th><th>Account</th><th class="text-right">Amount (TZS)</th></tr></thead><tbody>
            @foreach($expenses as $expense)<tr class="{{ $expense->reversed_at ? 'opacity-60' : '' }}"><td class="whitespace-nowrap">{{ $expense->expense_date->format('d M Y') }}</td><td><a class="font-medium hover:underline" href="{{ route('accounting.expenses.show', $expense) }}">{{ $expense->description }}</a></td><td>{{ $expense->account?->name }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($expense->amount) }}</td></tr>@endforeach</tbody></table></x-data-card>@endif
        @if($taxes->isNotEmpty())<x-data-card title="Tax kept back in their name"><table class="kade-table"><thead><tr><th>Date</th><th>Tax</th><th class="text-right">Price</th><th class="text-right">Kept back</th><th></th></tr></thead><tbody>
            @foreach($taxes as $tax)<tr><td class="whitespace-nowrap">{{ $tax->withheld_on->format('d M Y') }}</td><td>{{ \App\Services\Taxes::kindName($tax) }}<span class="block text-xs text-gray-600">{{ $tax->payment ? 'Handed over '.$tax->payment->paid_on->format('d M Y') : 'Not handed over yet' }}</span></td><td class="text-right tabular-nums">{{ number_format($tax->base) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($tax->amount) }}</td><td class="text-right">@include('accounting._certificate', ['row' => $tax])</td></tr>@endforeach</tbody></table></x-data-card>@endif
    </div>
    @include('partials.documents', ['kind' => 'supplier', 'owner' => $supplier, 'types' => \App\Models\Document::COST_TYPES, 'canAdd' => true, 'canDelete' => true, 'title' => 'Contracts and papers'])
</div>
<x-modal id="editSupplier" size="lg" icon="ph-pencil-simple" title="{{ $supplier->name }}"><form method="POST" action="{{ route('accounting.suppliers.update', $supplier) }}" class="space-y-4">@csrf @method('PUT') @include('accounting._supplier_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($supplier->is_active)> We still buy from them</label>@include('insurer._buttons', ['modal' => 'editSupplier', 'label' => 'Save'])</form></x-modal>
@if($errors->any())@push('scripts')<script>openModal('editSupplier')</script>@endpush @endif
@endsection
