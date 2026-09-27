@extends('layouts.app')

@section('title', 'Clients - KADEFinance')

@section('content')
<x-page-head icon="fa-users" title="Clients" subtitle="Management of client and borrower records">
    <x-slot:actions>
        <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-building"></i>
            <span>Centers</span>
        </a>
        <a href="{{ route('clients.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-user-plus"></i>
            <span>Register Client</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-users" tone="brand" label="Total" value="{{ number_format($stats['total']) }}" />
    <x-stat-card icon="fa-user-check" tone="green" label="Active" value="{{ number_format($stats['active']) }}" />
    <x-stat-card icon="fa-mars" tone="blue" label="Men" value="{{ number_format($stats['male']) }}" />
    <x-stat-card icon="fa-venus" tone="amber" label="Women" value="{{ number_format($stats['female']) }}" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="fa-search" type="text" name="search" value="{{ request('search') }}" placeholder="Name, phone, number..." />
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="fas fa-search"></i> Filter
        </button>
        @if(request()->has('search') || request()->has('status'))
            <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Clients table -->
<x-data-card title="Clients" :count="$clients->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>Number</th>
                <th>Client</th>
                <th>Phone</th>
                <th>Gender</th>
                <th>ID</th>
                <th>Branch</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($clients as $client)
            <tr>
                <td class="font-semibold" style="color:#800020;">{{ $client->client_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$client->full_name" tone="brand" />
                        <div>
                            <strong>{{ $client->full_name }}</strong>
                            <small>{{ $client->occupation ?? '—' }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $client->phone }}</td>
                <td>
                    <span class="badge {{ $client->gender === 'Male' ? 'badge-blue' : 'badge-purple' }}">
                        <i class="fas fa-{{ $client->gender === 'Male' ? 'mars' : 'venus' }}"></i>
                        {{ $client->gender }}
                    </span>
                </td>
                <td class="text-gray-500">{{ $client->id_type ?? '—' }}<br><span class="text-xs">{{ $client->id_number ?? '' }}</span></td>
                <td>{{ $client->branch?->name ?? '—' }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('clients.show', $client) }}"
                           class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('clients.edit', $client) }}"
                           class="kade-icon-btn kade-icon-btn-blue" title="Edit">
                            <i class="fas fa-pen"></i>
                        </a>
                        <form action="{{ route('clients.destroy', $client) }}" method="POST"
                              data-confirm="Are you sure you want to delete this client?" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7">
                    <x-empty icon="fa-users" title="No clients yet" subtitle="Click 'Register Client' to add one." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <x-slot:footer>
        <div class="px-6 py-4">{{ $clients->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection