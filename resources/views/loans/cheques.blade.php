@extends('layouts.app')

@section('title', 'Cheques - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
<x-page-head title="Cheques" subtitle="Given in advance by borrowers. A cheque pays the loan when the bank clears it." />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-article" label="Held" :value="Money::short($held)" />
    <x-stat-card icon="ph-calendar-check" label="Ready to bank" :value="number_format($ready)" />
    <x-stat-card icon="ph-bank" label="At the bank" :value="Money::short($banked)" />
    <x-stat-card icon="ph-warning" label="Bounced" :value="number_format($bounced)" />
</div>
<nav class="flex flex-wrap gap-2 mb-4" aria-label="Status">@foreach(['open' => 'Open', 'Cleared' => 'Cleared', 'Bounced' => 'Bounced', 'Returned' => 'Returned'] as $value => $label)<a href="{{ route('loans.cheques', ['status' => $value]) }}" class="kade-btn kade-btn-sm {{ $status === $value ? 'kade-btn-primary' : 'kade-btn-outline' }}" @if($status === $value) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav>
<section class="card">@include('loans._cheques', ['withLoan' => true])@if($cheques->hasPages())<div class="px-5 py-4">{{ $cheques->links() }}</div>@endif</section>
@endsection
