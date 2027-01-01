@extends('layouts.app')
@section('title', 'Support - FedhaDesk')
@section('content')
<x-page-head title="FedhaDesk Support" subtitle="Tell us what does not work, and read the answer here"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('askSupport')"><i class="ph ph-plus"></i> Ask for help</button></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="With FedhaDesk" :value="number_format($waiting)" hint2="We have to answer" />
    <x-stat-card icon="ph-chat-circle-text" label="Answered" :value="number_format($answered)" hint2="Waits for you to read" />
    <x-stat-card icon="ph-check-circle" label="Closed" :value="number_format($closed)" hint2="Settled" />
    <x-stat-card icon="ph-buildings" label="Branches" :value="number_format($branches)" :hint2="$room >= PHP_INT_MAX ? 'No limit in the plan' : 'Room for '.number_format($room)" />
</div>
<section class="card mb-20"><x-list-tools :rows="$requests" placeholder="Number or words" />@include('support._table', ['isPlatform' => false])</section>
@include('support._ask')
@include('support._chat')
@if($errors->any() || request()->boolean('new'))<script>document.addEventListener('DOMContentLoaded', () => openModal('askSupport'));</script>@endif
@endsection
