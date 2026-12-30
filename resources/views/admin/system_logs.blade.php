@extends('layouts.app')

@section('title', 'System Logs - FedhaDesk')

@section('content')
<div class="page-header no-margin">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-clock-counter-clockwise"></i>
        </div>
        <div>
            <h1>System Logs</h1>
            <p class="subtitle">All user activity across the system</p>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-clock-counter-clockwise" label="Total Entries" value="{{ number_format($total) }}" hint2="Since the start" />
    <x-stat-card icon="ph-calendar-dot" label="Today" value="{{ number_format($todayCount) }}" :hint2="today()->format('d M Y')" />
    <x-stat-card icon="ph-user-check" label="Active Users Logged" value="{{ $usersLog->count() }}" hint2="Names seen in the log" />
    <x-stat-card icon="ph-calendar-blank" label="Last 7 days" value="{{ number_format($weekCount) }}" :hint2="\App\Support\Money::share($weekCount, $total, 'of all entries')" />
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
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Filter</button>
                <a href="{{ route('admin.logs') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <x-list-tools :rows="$logs" /><div class="overflow-x-auto">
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
                        <i class="ph ph-clock-counter-clockwise text-4xl text-gray-300 block mb-3"></i>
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