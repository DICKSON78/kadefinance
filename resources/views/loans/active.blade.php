@extends('layouts.app')

@section('title', 'Active Loans - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-check-circle" icon-tone="green" title="Active Loans" :subtitle="$until ? 'With an installment to collect by '.$until->format('d M Y') : 'Loans currently in progress'">
    <x-slot:actions>
        @if($until)<a href="{{ route('loans.active') }}" class="kade-btn kade-btn-outline"><i class="ph ph-list"></i> Show all</a>@endif
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

@include('loans._table', ['loans' => $loans, 'title' => 'Active Loans'])
@endsection