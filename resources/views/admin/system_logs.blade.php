@extends('layouts.app')

@section('title', 'System Logs - KADEFinance')

@section('content')
<div class="page-header no-margin">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-history"></i>
        </div>
        <div>
            <h1>System Logs</h1>
            <p class="subtitle">All user activity across the system</p>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-history" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Total Entries</p>
            <p class="stat-value">{{ number_format($total) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-calendar-day" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">Today</p>
            <p class="stat-value">{{ number_format($todayCount) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(74,222,128,0.15);"><i class="fas fa-user-check" style="color:#22c55e;"></i></div>
        <div>
            <p class="stat-label">Active Users Logged</p>
            <p class="stat-value">{{ $usersLog->count() }}</p>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card mb-6">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.logs') }}" class="grid grid-cols-2 md:grid-cols-5 gap-4 items-end">
            <div>
                <label class="form-label">User</label>
                <x-form.select name="user">
                    <option value="">All users</option>
                    @foreach($usersLog as $u)
                        <option value="{{ $u }}" {{ request('user') === $u ? 'selected' : '' }}>{{ $u }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Date From</label>
                <x-form.input type="date" name="date_from" value="{{ request('date_from') }}" />
            </div>
            <div>
                <label class="form-label">Date To</label>
                <x-form.input type="date" name="date_to" value="{{ request('date_to') }}" />
            </div>
            <div>
                <label class="form-label">Search Activity</label>
                <x-form.input type="text" name="activity" value="{{ request('activity') }}" placeholder="e.g. Viewing clients" />
            </div>
            <div class="flex gap-2">
                <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-filter"></i> Filter</button>
                <a href="{{ route('admin.logs') }}" class="kade-btn kade-btn-outline"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>User</th>
                    <th>Activity</th>
                    <th>Browser</th>
                    <th>OS</th>
                    <th>IP Address</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                <tr>
                    <td class="text-gray-500 text-sm whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                    <td class="font-semibold text-gray-900">{{ $log->username ?? ($log->user?->name ?? '—') }}</td>
                    <td class="text-gray-600">
                        {{ $log->activity }}
                        <span class="text-gray-400 text-xs">({{ $log->method }} /{{ $log->path }})</span>
                    </td>
                    <td class="text-gray-500 text-sm">{{ $log->browser ?? '—' }} {{ $log->browser_version ?? '' }}</td>
                    <td class="text-gray-500 text-sm">{{ $log->os ?? '—' }}</td>
                    <td class="text-gray-400 text-sm">{{ $log->ip_address }}</td>
                    <td>
                        <span class="badge badge-{{ $log->status === 'success' ? 'green' : 'amber' }}">{{ $log->status }}</span>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-12">
                        <i class="fas fa-history text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No log entries recorded yet.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-6 py-4">
        {{ $logs->links() }}
    </div>
</div>
@endsection