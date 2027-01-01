@extends('layouts.app')
@section('title', 'Support - FedhaDesk')
@section('content')
<x-page-head title="Support" subtitle="What institutions ask for" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Waiting for us" :value="number_format($many['Waiting'] ?? 0)" hint2="Nobody answered yet" />
    <x-stat-card icon="ph-chat-circle-text" label="Answered" :value="number_format($many['Answered'] ?? 0)" hint2="With the institution" />
    <x-stat-card icon="ph-buildings" label="More branches" :value="number_format($branches)" hint2="Open requests to grow" />
    <x-stat-card icon="ph-check-circle" label="Closed" :value="number_format($many['Closed'] ?? 0)" hint2="Since the start" />
</div>
<div class="flex flex-wrap gap-2 mb-4">@foreach(['waiting' => ['Waiting', 'ph-hourglass-medium'], 'answered' => ['Answered', 'ph-chat-circle-text'], 'branches' => ['More branches', 'ph-buildings'], 'closed' => ['Closed', 'ph-check-circle']] as $key => [$name, $icon])<a href="{{ route('saas.support', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}" @if($show === $key) aria-current="page" @endif><i class="ph {{ $icon }}"></i> {{ $name }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$requests" placeholder="Number, words or institution" />@include('support._table', ['isPlatform' => true])</section>
@endsection
