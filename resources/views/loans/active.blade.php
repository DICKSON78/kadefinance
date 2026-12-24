@extends('layouts.app')

@section('title', 'Active Loans - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-check-circle" icon-tone="green" title="Active Loans" subtitle="Loans currently in progress">
    <x-slot:actions>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

@include('partials.filter-search', ['action' => route('loans.active'), 'placeholder' => 'Number, client name...'])

@include('loans._table', ['loans' => $loans, 'title' => 'Active Loans'])
@endsection