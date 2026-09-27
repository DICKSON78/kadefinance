@extends('layouts.app')

@section('title', 'Centers - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-building"></i>
        </div>
        <div>
            <h1>Centers</h1>
            <p class="subtitle">Collection centers, meetings and membership</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('clients.index') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-users"></i>
            <span>Borrowers</span>
        </a>
        <a href="{{ route('centers.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i>
            <span>New Center</span>
        </a>
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <p class="text-xs font-medium text-gray-500 mb-1">Total Centers</p>
        <p class="text-2xl font-bold text-gray-900">{{ number_format($stats['total']) }}</p>
    </div>
    <div class="stat-card">
        <p class="text-xs font-medium text-gray-500 mb-1">Active</p>
        <p class="text-2xl font-bold text-emerald-600">{{ number_format($stats['active']) }}</p>
    </div>
    <div class="stat-card">
        <p class="text-xs font-medium text-gray-500 mb-1">Members</p>
        <p class="text-2xl font-bold" style="color:#800020;">{{ number_format($stats['members']) }}</p>
    </div>
    <div class="stat-card">
        <p class="text-xs font-medium text-gray-500 mb-1">Meetings</p>
        <p class="text-2xl font-bold text-blue-600">{{ number_format($stats['meetings']) }}</p>
    </div>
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
            <i class="fas fa-filter"></i> Filter
        </button>
    </form>
</div>

@php $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday']; @endphp

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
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
                    <td class="font-semibold" style="color:#800020;">{{ $center->code ?? '—' }}</td>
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
                                <i class="fas fa-users"></i>
                            </a>
                            <a href="{{ route('centers.meetings', $center) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Meetings">
                                <i class="fas fa-calendar-alt"></i>
                            </a>
                            <a href="{{ route('centers.edit', $center) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form method="POST" action="{{ route('centers.toggle', $center) }}" class="inline">
                                @csrf
                                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm" title="Toggle status"
                                    data-confirm="Toggle status for {{ $center->name }}?">
                                    <i class="fas {{ $center->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-12">
                        <i class="fas fa-building text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No centers found.</p>
                        <a href="{{ route('centers.create') }}" class="inline-block mt-2 text-sm font-semibold hover:underline" style="color:#800020;">
                            Add your first center
                        </a>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-6 py-4">{{ $centers->links() }}</div>
</div>
@endsection