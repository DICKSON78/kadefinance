@extends('layouts.app')

@section('title', $center->name . ' - FedhaDesk')

@section('content')
@php $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday']; @endphp

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-buildings"></i>
        </div>
        <div>
            <h1>{{ $center->name }}</h1>
            <p class="subtitle">{{ $center->code }}</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('centers.meetings', $center) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-calendar-blank"></i>
            <span>Meetings</span>
        </a>
        @can('clients.manage')
        <a href="{{ route('centers.edit', $center) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-pencil-simple-line"></i>
            <span>Edit</span>
        </a>
        @endcan
        <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

<x-hero :title="$center->name" icon="ph-map-pin" over="Center" :status="$center->is_active ? 'Active' : 'Inactive'" :tone="$center->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $center->code], ['ph-users', $center->members_count.' members'], ['ph-buildings', $center->branch?->name], ['ph-map-pin', $center->address]]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-calendar-dots" label="Meeting" value="{{ ucfirst($center->meeting_frequency ?: 'Weekly') }}" hint2="{{ $days[$center->meeting_day] ?? 'Any day' }}{{ $center->meeting_time ? ' at ' . \Carbon\Carbon::parse($center->meeting_time)->format('H:i') : '' }}" />
    <x-stat-card icon="ph-users-three" label="Members" value="{{ $center->members_count }}" :hint2="$center->groups->count().' '.Str::plural('group', $center->groups->count())" />
    <x-stat-card icon="ph-user-check" label="Attendance" :value="$meetings->sum('attendance_count') > 0 ? round($meetings->sum('present_count') / $meetings->sum('attendance_count') * 100).'%' : '—'" :hint2="$meetings->count().' '.Str::plural('meeting', $meetings->count())" />
    <x-stat-card icon="ph-check-circle" label="Status" value="{{ $center->is_active ? 'Active' : 'Inactive' }}" :hint2="$center->address ?: 'No address written'" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Members ({{ $center->members_count }})</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Client</th>
                        <th>Phone</th>
                        <th>Groups</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($center->members as $member)
                    <tr>
                        <td class="text-gray-500">{{ $member->client_no }}</td>
                        <td>
                            <x-person :of="$member" :href="route('clients.show', $member)" />
                        </td>
                        <td class="text-gray-500">{{ $member->phone }}</td>
                        <td class="text-gray-500">—</td>
                        <td>
                            @can('clients.manage')
                            <form method="POST" action="{{ route('centers.members.remove', [$center, $member]) }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm" data-confirm="Remove {{ $member->full_name }} from {{ $center->name }}?">
                                    <i class="ph ph-user-minus"></i>
                                </button>
                            </form>
                            @endcan
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="text-center py-10 text-gray-400">No members yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Add Member</h3>
        </div>
        @can('clients.manage')
        <form method="POST" action="{{ route('centers.members.add', $center) }}" class="card-body">
            @csrf
            <label class="form-label">Client</label>
            <x-form.select name="client_id" required>
                <option value="">Select client...</option>
                @foreach($clients as $client)
                    <option value="{{ $client->id }}">{{ $client->full_name }} ({{ $client->client_no }})</option>
                @endforeach
            </x-form.select>
            <button type="submit" class="kade-btn kade-btn-primary w-full mt-3">
                <i class="ph ph-user-plus"></i> Add to Center
            </button>
        </form>
        @endcan
    </div>
</div>

<div class="card mt-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Recent Meetings</h3>
        <a href="{{ route('centers.meetings', $center) }}" class="text-xs font-semibold hover:underline" style="color:#4E5186;">View all →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Attendance</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                @forelse($meetings->take(5) as $meeting)
                <tr>
                    <td class="text-gray-500">{{ $meeting->meeting_date?->format('d M Y') }}</td>
                    <td><span class="badge badge-brand">{{ str_replace('_', ' ', $meeting->status) }}</span></td>
                    <td class="text-gray-500">{{ $meeting->attendance_count }}</td>
                    <td class="text-gray-500">{{ $meeting->notes ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No meetings yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-6"><x-extra-forms kind="center" :record="$center" /></div>
@endsection
