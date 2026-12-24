@extends('layouts.app')

@section('title', 'Pending Loans - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-hourglass-medium" icon-tone="gold" title="Pending Loans" subtitle="Loans still awaiting approval">
    <x-slot:actions>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

@include('partials.filter-search', ['action' => route('loans.pending'), 'placeholder' => 'Number, client name...'])

@include('loans._table', ['loans' => $loans, 'title' => 'Pending Loans'])
@endsection