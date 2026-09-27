@extends('layouts.app')

@section('title', 'Edit Group - ' . $group->name)

@section('content')
<x-page-head icon="fa-users" title="Edit Group" subtitle="{{ $group->name }}">
    <x-slot:actions>
        <a href="{{ route('clients.groups.show', $group) }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i>
            <span>Back</span>
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar mb-6" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="fas fa-exclamation-triangle mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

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
            <i class="fas fa-save"></i>
            <span>Save Changes</span>
        </button>
    </div>
</form>
@endsection