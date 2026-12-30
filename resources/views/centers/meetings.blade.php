@extends('layouts.app')

@section('title', 'Meetings - ' . $center->name . ' - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-calendar-blank"></i>
        </div>
        <div>
            <h1>{{ $center->name }}</h1>
            <p class="subtitle">Meeting history and management</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('centers.show', $center) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-users-three"></i>
            <span>Members</span>
        </a>
        <a href="{{ route('centers.index') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-arrow-left"></i>
            <span>Back</span>
        </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Meetings</h3>
        </div>
        <x-list-tools :rows="$meetings" /><div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Came</th>
                        <th class="text-right">Collected</th>
                        <th>Notes</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($meetings as $i => $meeting)
                    <tr>
                        <td class="text-gray-500">{{ $meetings->firstItem() + $i }}</td>
                        <td class="font-semibold">{{ $meeting->meeting_date?->format('d M Y') }}</td>
                        <td class="text-gray-500">{{ $meeting->meeting_time ?? '—' }}</td>
                        <td><span class="badge badge-brand">{{ str_replace('_', ' ', $meeting->status) }}</span></td>
                        <td>{{ $meeting->present_count }} of {{ $meeting->attendance_count }}</td>
                        <td class="text-right tabular-nums">{{ number_format($meeting->collected) }}</td>
                        <td class="text-gray-500">{{ $meeting->notes ?? '—' }}</td>
                        <td>
                            <a href="{{ route('centers.attendance', $meeting) }}" class="kade-btn kade-btn-outline kade-btn-sm">
                                <i class="ph ph-clipboard-text"></i>
                                <span>Collection sheet</span>
                            </a>
                            <x-record-actions kind="center-meeting" :record="$meeting" />
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-10 text-gray-400">No meetings yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4">{{ $meetings->links() }}</div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Start New Meeting</h3>
        </div>
        @can('clients.manage')
        <form method="POST" action="{{ route('centers.meetings.store', $center) }}" class="card-body">
            @csrf
            <div class="mb-4">
                <label class="form-label">Meeting Date</label>
                <x-form.input type="date" name="meeting_date" value="{{ old('meeting_date', now()->toDateString()) }}" required />
            </div>
            <div class="mb-4">
                <label class="form-label">Time</label>
                <x-form.input type="time" name="meeting_time" value="{{ old('meeting_time', $center->meeting_time ? \Carbon\Carbon::parse($center->meeting_time)->format('H:i') : '') }}" />
            </div>
            <div class="mb-4">
                <label class="form-label">Status</label>
                <x-form.select name="status">
                    @foreach(['Scheduled' => 'Scheduled', 'In_Progress' => 'In Progress', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled'] as $val => $lbl)
                        <option value="{{ $val }}" {{ old('status', 'Scheduled') == $val ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div class="mb-4">
                <label class="form-label">Notes</label>
                <x-form.textarea name="notes" rows="2" placeholder="Meeting notes...">{{ old('notes') }}</x-form.textarea>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary w-full">
                <i class="ph ph-plus"></i> Start Meeting
            </button>
        </form>
        @endcan
    </div>
</div>
@endsection