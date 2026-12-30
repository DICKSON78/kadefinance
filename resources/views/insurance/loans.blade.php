@extends('layouts.app')

@section('title', 'Insured loans - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'insurance'])
<x-page-head title="Loan insurance cover" subtitle="The fee is set on the loan product and taken when the loan is paid out." />

<x-stat-cards :cards="$cards" />

<div class="flex gap-2 mb-4">
    <a href="{{ route('insurance.loans') }}" class="kade-chip {{ $cover === 'insured' ? 'active' : '' }}">Insured</a>
    <a href="{{ route('insurance.loans', ['cover' => 'none']) }}" class="kade-chip {{ $cover === 'none' ? 'active' : '' }}">Open loans without cover</a>
</div>

<section class="card">
<x-list-tools :rows="$loans" />
    @include('insurance._table')
    @if($loans->hasPages())
        <div class="px-5 py-3">{{ $loans->links() }}</div>
    @endif
</section>
@endsection
