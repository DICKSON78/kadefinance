@extends('layouts.app')

@section('title', 'Edit Group - ' . $group->name)

@section('content')
<x-page-head icon="ph-users-three" title="Edit Group" subtitle="{{ $group->name }}">
    <x-slot:actions>
        <a href="{{ route('clients.groups.show', $group) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back</span>
        </a>
    </x-slot:actions>
</x-page-head>

@php
    $clients = \App\Models\Client::where('is_active', true)->orderBy('first_name')->get();
    $selectedMemberIds = $group->members->pluck('id')->toArray();
    $groupMembers = $group->members->pluck('id')->toArray();
@endphp

<form action="{{ route('clients.groups.update', $group) }}" method="POST">
    @csrf
    @method('PUT')
    @include('clients.groups._form', ['group' => $group, 'clients' => $clients])
    <div class="mt-6 flex items-center justify-end gap-3">
        <a href="{{ route('clients.groups.show', $group) }}" class="kade-btn kade-btn-outline">Cancel</a>
        <button type="submit" class="kade-btn kade-btn-primary">
            <i class="ph ph-floppy-disk"></i>
            <span>Save Changes</span>
        </button>
    </div>
</form>
@endsection