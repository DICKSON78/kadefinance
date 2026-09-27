@extends('layouts.app')

@section('title', 'New Group - KADEFinance')

@section('content')
<x-page-head icon="fa-users" title="Create Group" subtitle="Create a new members group">
    <x-slot:actions>
        <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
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
@endphp

<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    <form action="{{ route('clients.groups.store') }}" method="POST" class="divide-y divide-gray-200">
        @include('clients.groups._form', ['group' => new \App\Models\Group, 'clients' => $clients])

        <div class="sticky bottom-0 bg-white px-6 py-5 border-t border-gray-200 flex items-center justify-end gap-3">
            <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
                <i class="fas fa-times"></i> Cancel
            </a>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="fas fa-save"></i> Save Group
            </button>
        </div>
    </form>
</div>
@endsection
