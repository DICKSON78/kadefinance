@extends('layouts.app')
@section('title', 'Collateral Register - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-warehouse" title="Collateral Register" subtitle="Collateral held to secure loans" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-warehouse" label="Value held" :value="Money::short($heldValue)" :hint2="'About '.Money::short($held->isEmpty() ? 0 : $heldValue / $held->count()).' each'" />
    <x-stat-card icon="ph-package" label="Items held" :value="number_format($held->count())" :hint2="number_format($counts->get('Released', 0)).' released, '.number_format($counts->get('Sold', 0)).' sold'" />
    <x-stat-card icon="ph-hand-coins" label="Loans secured" :value="number_format($secured)" :hint2="'Of '.number_format($openLoans).' open '.Str::plural('loan', $openLoans)" />
    <x-stat-card icon="ph-warning" label="Not covered enough" :value="number_format($shortfalls->count())" :hint2="$shortfalls->isEmpty() ? 'Nothing is missing' : Money::short($shortfalls->sum('amount')).' missing'" />
</div>
@if($shortfalls->isNotEmpty())
<section class="card mb-4">
    <div class="card-header"><h2 class="font-semibold">Loans that are not covered</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Loan</th><th>Borrower</th><th>Since</th><th>Make good by</th><th class="text-right">Missing</th></tr></thead>
        <tbody>@foreach($shortfalls as $short)<tr><td><a href="{{ route('loans.show', $short->loan_id) }}#security" class="font-medium text-[#4E5186] hover:underline">{{ $short->loan?->loan_no }}</a></td><td><x-person :of="$short->loan?->client" /></td><td>{{ $short->found_on->format('d M Y') }}</td><td class="{{ $short->cure_by->isPast() ? 'text-red-700 font-medium' : '' }}">{{ $short->cure_by->format('d M Y') }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($short->amount) }}</td></tr>@endforeach</tbody></table></div>
</section>
@endif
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
                <option value="Sold" @selected(request('status') === 'Sold')>Sold</option>
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold"><i class="ph ph-magnifying-glass"></i> Search</button>
    </form>
</div>

<div>
    <x-data-card :rows="$collaterals" title="Collateral" :count="$collaterals->total()">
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
                    <td><a href="{{ route('loans.show', $collateral->loan_id) }}" class="text-sm font-semibold hover:underline" style="color:#4E5186;">{{ $collateral->loan?->loan_no }}</a></td>
                    <td><x-person :of="$collateral->loan?->client" /></td>
                    <td>{{ $collateral->type?->name }}</td>
                    <td><div class="flex items-center gap-3">@if($photo = $collateral->documents->first(fn ($document) => $document->look() === 'image'))<button type="button" class="paper-thumb !w-11 !h-11" data-look="image" data-look-url="{{ route('documents.show', $photo) }}" data-look-name="{{ $collateral->label() }}" aria-label="Look at {{ $collateral->label() }}"><img src="{{ route('documents.thumb', $photo) }}" alt="" loading="lazy"></button>@endif<span>{{ $collateral->label() }}</span></div></td>
                    <td>{{ $collateral->document_ref ?? '—' }}@if($paper = $collateral->documents->firstWhere('type', 'Collateral document')) <button type="button" class="kade-icon-btn" title="Look at the paper" aria-label="Look at the paper" data-look="{{ $paper->look() }}" data-look-url="{{ route('documents.show', $paper) }}" data-look-name="{{ $collateral->label() }}"><i class="ph ph-eye"></i></button>@endif</td>
                    <td class="text-right tabular-nums font-semibold">TZS {{ number_format($collateral->value) }}</td>
                    <td class="text-gray-500 text-sm">{{ $collateral->valuation_date?->format('d M Y') ?? '—' }}@if($collateral->status === 'Active' && $cover->isOutdated($collateral)) <span class="badge badge-red">Too old</span>@endif</td>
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
