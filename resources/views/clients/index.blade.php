@extends('layouts.app')

@section('title', 'Clients - FedhaDesk')

@section('content')
<x-page-head icon="ph-users-three" title="Clients" subtitle="Management of client and borrower records">
    <x-slot:actions>
        <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-buildings"></i>
            <span>Centers</span>
        </a>
        @can('clients.manage')
        <a href="{{ route('clients.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-user-plus"></i>
            <span>Register Client</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-users-three" tone="brand" label="Total" value="{{ number_format($stats['total']) }}" :hint2="number_format($stats['new']).' new this month'" />
    <x-stat-card icon="ph-user-check" tone="green" label="Active" value="{{ number_format($stats['active']) }}" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all clients')" />
    <x-stat-card icon="ph-gender-male" tone="blue" label="Men" value="{{ number_format($stats['male']) }}" :hint2="\App\Support\Money::share($stats['male'], $stats['total'], 'of all clients')" />
    <x-stat-card icon="ph-gender-female" tone="amber" label="Women" value="{{ number_format($stats['female']) }}" :hint2="\App\Support\Money::share($stats['female'], $stats['total'], 'of all clients')" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Name, phone, number..." />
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
            <i class="ph ph-magnifying-glass"></i> Filter
        </button>
        @if(request()->has('search') || request()->has('status'))
            <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Clients table -->
<x-data-card :rows="$clients" title="Clients" :count="$clients->total()">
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
                <td class="font-semibold" style="color:#4E5186;">{{ $client->client_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$client->full_name" :photo="$client->photoUrl()" />
                        <div>
                            <strong>{{ $client->full_name }}</strong>
                            <small>{{ $client->occupation ?? '—' }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $client->phone }}</td>
                <td>
                    <span class="badge {{ $client->gender === 'Male' ? 'badge-blue' : 'badge-purple' }}">
                        <i class="ph ph-{{ $client->gender === 'Male' ? 'gender-male' : 'gender-female' }}"></i>
                        {{ $client->gender }}
                    </span>
                </td>
                <td class="text-gray-500">{{ $client->id_type ?? '—' }}<br><span class="text-xs">{{ $client->id_number ?? '' }}</span></td>
                <td>{{ $client->branch?->name ?? '—' }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('clients.show', $client) }}"
                           class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                        @can('clients.manage')
                        <a href="{{ route('clients.edit', $client) }}"
                           class="kade-icon-btn kade-icon-btn-blue" title="Edit">
                            <i class="ph ph-pencil-simple"></i>
                        </a>
                        @endcan
                        @can('clients.manage')
                        <form action="{{ route('clients.destroy', $client) }}" method="POST"
                              data-confirm="Are you sure you want to delete this client?" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete">
                                <i class="ph ph-trash"></i>
                            </button>
                        </form>
                        @endcan
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7">
                    <x-empty icon="ph-users-three" title="No clients yet" subtitle="Click 'Register Client' to add one." />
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