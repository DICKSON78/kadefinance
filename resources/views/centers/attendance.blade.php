@extends('layouts.app')

@section('title', 'Attendance - ' . $meeting->center->name . ' - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-clipboard-text"></i>
        </div>
        <div>
            <h1>Meeting Attendance</h1>
            <p class="subtitle">{{ $meeting->center->name }} · {{ $meeting->meeting_date?->format('d M Y') }}</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('centers.meetings', $meeting->center) }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Meetings</span>
        </a>
    </div>
</div>

@php
    $records = $meeting->attendance;
@endphp

@if($records->isEmpty() && $meeting->center->members->isEmpty())
    <div class="card mb-6">
        <div class="card-body text-center py-10 text-gray-400">
            <i class="ph ph-users-three text-4xl text-gray-300 block mb-3"></i>
            <p>This center has no members yet. Add members before taking attendance.</p>
            <a href="{{ route('centers.show', $meeting->center) }}" class="inline-block mt-2 text-sm font-semibold hover:underline" style="color:#2F5D5B;">Manage members</a>
        </div>
    </div>
@endif

<div class="card">
    <form method="POST" action="{{ route('centers.attendance.save', $meeting) }}">
        @csrf
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Client No.</th>
                        <th>Present</th>
                        <th>Status</th>
                        <th>Collected Amount (TZS)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records->sortBy(fn ($r) => $r->client?->first_name ?? '') as $record)
                    @continue(!$record->client)
                    <tr>
                        <td class="font-semibold">{{ $record->client->full_name }}</td>
                        <td class="text-gray-500">{{ $record->client->client_no }}</td>
                        <td>
                            <input type="hidden" name="attendance[{{ $record->client_id }}][present]" value="0">
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="attendance[{{ $record->client_id }}][present]" value="1"
                                    {{ $record->present ? 'checked' : '' }} class="w-4 h-4">
                            </label>
                        </td>
                        <td><span class="badge {{ $record->present ? 'badge-green' : 'badge-red' }}">{{ $record->status }}</span></td>
                        <td>
                            <x-form.input type="number" name="attendance[{{ $record->client_id }}][collected_amount]"
                                value="{{ $record->collected_amount }}" min="0" step="1000" style="max-width:160px;" />
                        </td>
                    </tr>
                    @empty
                    @foreach($meeting->center->members as $member)
                    <tr>
                        <td class="font-semibold">{{ $member->full_name }}</td>
                        <td class="text-gray-500">{{ $member->client_no }}</td>
                        <td>
                            <input type="hidden" name="attendance[{{ $member->id }}][present]" value="0">
                            <label class="inline-flex items-center gap-2">
                                <input type="checkbox" name="attendance[{{ $member->id }}][present]" value="1" checked class="w-4 h-4">
                            </label>
                        </td>
                        <td><span class="badge badge-green">Present</span></td>
                        <td>
                            <x-form.input type="number" name="attendance[{{ $member->id }}][collected_amount]" value="0" min="0" step="1000" style="max-width:160px;" />
                        </td>
                    </tr>
                    @endforeach
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-6 py-4 flex items-center gap-2">
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Attendance
            </button>
        </div>
    </form>
</div>
@endsection