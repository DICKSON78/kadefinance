@extends('layouts.app')

@section('title', 'New Group - FedhaDesk')

@section('content')
<x-page-head icon="ph-users-three" title="Create Group" subtitle="Create a new members group">
    <x-slot:actions>
        <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back</span>
        </a>
    </x-slot:actions>
</x-page-head>

@php
    $clients = \App\Models\Client::where('is_active', true)->orderBy('first_name')->get();
@endphp

<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    <form action="{{ route('clients.groups.store') }}" method="POST" class="divide-y divide-gray-200">
        @include('clients.groups._form', ['group' => new \App\Models\Group, 'clients' => $clients])

        <div class="sticky bottom-0 bg-white px-6 py-5 border-t border-gray-200 flex items-center justify-end gap-3">
            <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Cancel
            </a>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Group
            </button>
        </div>
    </form>
</div>
@endsection
