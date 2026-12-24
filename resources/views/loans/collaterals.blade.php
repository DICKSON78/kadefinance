@extends('layouts.app')
@section('title', 'Collateral Register - KADEFinance')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-warehouse" title="Collateral Register" subtitle="Collateral held to secure loans" />

<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Loan number or description..."/>
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                <option value="Active" @selected(request('status') === 'Active')>Held</option>
                <option value="Released" @selected(request('status') === 'Released')>Released</option>
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold"><i class="ph ph-magnifying-glass"></i> Search</button>
    </form>
</div>

<x-stat-card icon="ph-warehouse" tone="brand" label="Value of Collateral Held" value="TZS {{ number_format($heldValue) }}" />

<div class="mt-6">
    <x-data-card title="Collateral" :count="$collaterals->total()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Loan</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Document</th>
                    <th class="text-right">Value</th>
                    <th>Valued</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($collaterals as $collateral)
                <tr>
                    <td><a href="{{ route('loans.show', $collateral->loan_id) }}" class="text-sm font-semibold hover:underline" style="color:#2F5D5B;">{{ $collateral->loan?->loan_no }}</a></td>
                    <td>{{ $collateral->loan?->client?->full_name ?? '—' }}</td>
                    <td>{{ $collateral->type?->name }}</td>
                    <td>{{ $collateral->description }}</td>
                    <td>{{ $collateral->document_ref ?? '—' }}</td>
                    <td class="text-right tabular-nums font-semibold">TZS {{ number_format($collateral->value) }}</td>
                    <td class="text-gray-500 text-sm">{{ $collateral->valuation_date?->format('d/m/Y') ?? '—' }}</td>
                    <td><span class="badge badge-{{ $collateral->status === 'Active' ? 'green' : 'gray' }}">{{ $collateral->status === 'Active' ? 'Held' : $collateral->status }}</span></td>
                    <td>
                        @if($collateral->status === 'Active' && in_array($collateral->loan?->status, ['Paid', 'Rejected', 'Pending']) && auth()->user()->can('loans.approve'))
                        <form action="{{ route('loans.collaterals.release', $collateral) }}" method="POST" data-confirm="Release this collateral to the client?">
                            @csrf
                            <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Release</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="9">
                    <x-empty icon="ph-warehouse" title="No collateral" subtitle="Collateral is registered on the loan page." />
                </td></tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>
            <div class="px-6 py-4">{{ $collaterals->links() }}</div>
        </x-slot:footer>
    </x-data-card>
</div>
@endsection
