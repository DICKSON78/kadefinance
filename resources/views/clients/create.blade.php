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

<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    <form action="{{ route('clients.store') }}" method="POST" class="divide-y divide-gray-200">
        @csrf
        @if($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif
        @include('clients._form', ['client' => $client])

        <div class="sticky bottom-0 bg-white px-6 py-5 border-t border-gray-200 flex items-center justify-end gap-3">
            <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Cancel
            </a>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Client
            </button>
        </div>
    </form>
</div>
@endsection