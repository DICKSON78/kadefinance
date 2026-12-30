@extends('layouts.app')

@section('title', 'Centers - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <h1>Centers</h1>
            <p class="subtitle">Collection centers, meetings and membership</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-users-three"></i>
            <span>Borrowers</span>
        </a>
        @can('clients.manage')
        <a href="{{ route('centers.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i>
            <span>New Center</span>
        </a>
        @endcan
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-map-pin" label="Total Centers" value="{{ number_format($stats['total']) }}" hint2="Places where groups meet" />
    <x-stat-card icon="ph-check-circle" label="Active" value="{{ number_format($stats['active']) }}" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all centers')" />
    <x-stat-card icon="ph-users-three" label="Members" value="{{ number_format($stats['members']) }}" :hint2="'About '.number_format($stats['total'] > 0 ? $stats['members'] / $stats['total'] : 0).' in each center'" />
    <x-stat-card icon="ph-calendar-dots" label="Meetings" value="{{ number_format($stats['meetings']) }}" hint2="Recorded so far" />
</div>

<div class="card mb-6">
    <form method="GET" class="card-body flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input type="text" name="search" value="{{ request('search') }}" placeholder="Name or code..." />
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
            <i class="ph ph-funnel"></i> Filter
        </button>
    </form>
</div>

@php $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday']; @endphp

<div class="card">
    <x-list-tools :rows="$centers" /><div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th data-mark="ph-map-pin">Name</th>
                    <th>Meeting</th>
                    <th>Day / Time</th>
                    <th>Members</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($centers as $center)
                <tr>
                    <td class="font-semibold" style="color:#4E5186;">{{ $center->code ?? '—' }}</td>
                    <td>{{ $center->name }}</td>
                    <td>{{ ucfirst($center->meeting_frequency ?: 'Weekly') }}</td>
                    <td class="text-gray-500 text-sm">
                        {{ $days[$center->meeting_day] ?? '—' }}{{ $center->meeting_time ? ' ' . \Carbon\Carbon::parse($center->meeting_time)->format('H:i') : '' }}
                    </td>
                    <td><span class="badge badge-brand">{{ number_format($center->members_count) }}</span></td>
                    <td>
                        <span class="badge {{ $center->is_active ? 'badge-green' : 'badge-gray' }}">{{ $center->is_active ? 'Active' : 'Inactive' }}</span>
                    </td>
                    <td>
                        <div class="flex items-center gap-1">
                            <a href="{{ route('centers.show', $center) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Members">
                                <i class="ph ph-users-three"></i>
                            </a>
                            <a href="{{ route('centers.meetings', $center) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Meetings">
                                <i class="ph ph-calendar-blank"></i>
                            </a>
                            @can('clients.manage')
                            <a href="{{ route('centers.edit', $center) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Edit">
                                <i class="ph ph-pencil-simple-line"></i>
                            </a>
                            @endcan
                            @can('clients.manage')
                            <form method="POST" action="{{ route('centers.toggle', $center) }}" class="inline">
                                @csrf
                                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm" title="Toggle status"
                                    data-confirm="Toggle status for {{ $center->name }}?">
                                    <i class="ph {{ $center->is_active ? 'ph-toggle-right' : 'ph-toggle-left' }}"></i>
                                </button>
                            </form>
                            @endcan
                            <x-record-actions kind="center" :record="$center" />
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-12">
                        <i class="ph ph-buildings text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No centers found.</p>
                        @can('clients.manage')
                        <a href="{{ route('centers.create') }}" class="inline-block mt-2 text-sm font-semibold hover:underline" style="color:#4E5186;">
                            Add your first center
                        </a>
                        @endcan
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-6 py-4">{{ $centers->links() }}</div>
</div>
@endsection