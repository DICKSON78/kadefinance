@extends('layouts.app')

@section('title', 'Edit Client - ' . $client->full_name)

@section('content')
<x-page-head icon="ph-user-gear" title="Edit Client" subtitle="{{ $client->full_name }} — {{ $client->client_no }}">
    <x-slot:actions>
        <a href="{{ route('clients.show', $client) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back</span>
        </a>
    </x-slot:actions>
</x-page-head>

<form action="{{ route('clients.update', $client) }}" method="POST" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    <x-steps save="Save changes" filled>
        <x-slot:under>@include('clients._profile_donut')</x-slot:under>
        @include('clients._form', ['client' => $client])
    </x-steps>
</form>
@endsection