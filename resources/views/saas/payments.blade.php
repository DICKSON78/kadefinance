@extends('layouts.app')
@section('title', 'Invoices and payments - FedhaDesk')
@section('content')
<x-page-head title="Invoices & Payments" subtitle="What institutions pay for their plans" />
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['all' => ['All', 'ph-list'], 'waiting' => ['Waiting', 'ph-hourglass-medium'], 'paid' => ['Paid', 'ph-check-circle']] as $key => [$name, $icon])<a href="{{ route('saas.payments', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}" @if($show === $key) aria-current="page" @endif><i class="ph {{ $icon }}"></i> {{ $name }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$invoices" placeholder="Invoice number or institution" />
    <div class="overflow-x-auto">@include('saas._invoices', ['withInstitution' => true])</div>
    @if($invoices->hasPages())<div class="px-5 py-4">{{ $invoices->links() }}</div>@endif</section>
@include('saas._paid')
@endsection
