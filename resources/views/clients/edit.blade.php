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

<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    <form action="{{ route('clients.update', $client) }}" method="POST" class="divide-y divide-gray-200">
        @csrf
        @method('PUT')
        @include('clients._form', ['client' => $client])

        <div class="sticky bottom-0 bg-white px-6 py-5 border-t border-gray-200 flex items-center justify-end gap-3">
            <a href="{{ route('clients.show', $client) }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Cancel
            </a>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Changes
            </button>
        </div>
    </form>
</div>
@endsection