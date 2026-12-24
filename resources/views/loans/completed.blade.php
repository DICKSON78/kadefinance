@extends('layouts.app')

@section('title', 'Completed Loans - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-clipboard-text" icon-tone="green" title="Completed Loans" subtitle="Fully repaid and closed loans">
    <x-slot:actions>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

@include('partials.filter-search', ['action' => route('loans.completed'), 'placeholder' => 'Number, client name...'])

@include('loans._table', ['loans' => $loans, 'title' => 'Completed Loans'])
@endsection