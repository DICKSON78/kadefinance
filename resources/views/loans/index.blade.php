@extends('layouts.app')

@section('title', 'Loans - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-hand-coins" title="Loans" subtitle="All loans, applications and repayments">
    <x-slot:actions>
        <a href="{{ route('loans.applications') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-tray"></i>
            <span>Applications{{ $stats['pending'] > 0 ? ' ('.$stats['pending'].')' : '' }}</span>
        </a>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i>
            <span>Add Loan</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-invoice" tone="brand" label="Total" value="{{ number_format($stats['total']) }}" hint2="Applications and loans" />
    <x-stat-card icon="ph-check-circle" tone="green" label="Active" value="{{ number_format($stats['active']) }}" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all loans')" />
    <x-stat-card icon="ph-money" tone="blue" label="Total Disbursed" value="TZS {{ number_format($stats['disbursed_total']) }}" hint2="Since the start" />
    <x-stat-card icon="ph-warning" tone="red" label="Outstanding Balance" value="TZS {{ number_format($stats['outstanding']) }}" hint2="Principal and interest left" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Loan no., client name..."/>
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                @foreach(['Pending'=>'Pending','Approved'=>'Approved','Disbursed'=>'Disbursed','Active'=>'Active','Paid'=>'Paid','Rejected'=>'Rejected','Written_Off'=>'Written Off','Bad'=>'Bad'] as $val => $lbl)
                    <option value="{{ $val }}" {{ request('status') === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                @endforeach
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Search
        </button>
        @if(request('search') || request('status'))
            <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline">Clear</a>
        @endif
    </form>
</div>

@include('loans._table', ['loans' => $loans, 'title' => 'Loans'])
@endsection