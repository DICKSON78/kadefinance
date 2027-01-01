@extends('layouts.app')

@section('title', 'Register Client - FedhaDesk')

@section('content')
<x-page-head icon="ph-user-plus" title="Register Client" subtitle="Add a new client to the system">
    <x-slot:actions>
        <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to List</span>
        </a>
    </x-slot:actions>
</x-page-head>

<form action="{{ route('clients.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif
    <x-steps save="Save client" drafts>
        <x-slot:under>@include('clients._profile_donut')</x-slot:under>
        @include('clients._form', ['client' => $client])
    </x-steps>
</form>
@endsection