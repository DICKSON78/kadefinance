@extends('layouts.app')

@section('title', 'Audit Trail - FedhaDesk')

@section('content')
<div class="page-header no-margin">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-clipboard-text"></i>
        </div>
        <div>
            <h1>Audit Trail</h1>
            <p class="subtitle">Record of create, update, delete and authorization actions</p>
        </div>
    </div>
</div>

<x-stat-cards :cards="$cards" />

<!-- Filters -->
<div class="card mb-6">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.audit') }}" class="grid grid-cols-2 md:grid-cols-6 gap-4 items-end">
            <div>
                <label class="form-label">Action</label>
                <x-form.select name="action">
                    <option value="">All actions</option>
                    @foreach($actions as $a)
                        <option value="{{ $a }}" {{ request('action') === $a ? 'selected' : '' }}>{{ $a }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Entity Type</label>
                <x-form.select name="entity_type">
                    <option value="">All entities</option>
                    @foreach($entityTypes as $e)
                        <option value="{{ $e }}" {{ request('entity_type') === $e ? 'selected' : '' }}>{{ $e }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Entity ID</label>
                <x-form.input type="number" name="entity_id" value="{{ request('entity_id') }}" placeholder="e.g. 12" />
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
                <label class="form-label">Search</label>
                <x-form.input type="text" name="search" value="{{ request('search') }}" placeholder="User, summary..." />
            </div>
            <div class="col-span-2 md:col-span-6 flex gap-2">
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Filter</button>
                <a href="{{ route('admin.audit') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i> Reset</a>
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
                    <th>Action</th>
                    <th>Entity</th>
                    <th>Summary</th>
                    <th>IP Address</th>
                    <th class="text-right">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                <tr>
                    <td class="text-gray-500 text-sm whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                    <td class="font-semibold text-gray-900">{{ $log->username ?? ($log->user?->name ?? '—') }}</td>
                    <td>
                        @php
                            $badge = match ($log->action) {
                                'CREATE' => 'green',
                                'UPDATE' => 'amber',
                                'DELETE' => 'red',
                                'LOGIN', 'LOGOUT' => 'blue',
                                'APPROVE', 'DISBURSE' => 'purple',
                                default => 'gray',
                            };
                        @endphp
                        <span class="badge badge-{{ $badge }}">{{ $log->action }}</span>
                    </td>
                    <td class="text-gray-500">
                        <span class="text-xs font-medium text-gray-700">{{ $log->entity_type }}</span>
                        @if($log->entity_code)
                            <span class="text-gray-400">({{ $log->entity_code }})</span>
                        @endif
                    </td>
                    <td class="text-gray-600 max-w-xs truncate">{{ $log->summary }}</td>
                    <td class="text-gray-400 text-sm">{{ $log->ip_address }}</td>
                    <td class="text-right">
                        <a href="{{ route('admin.audit.show', $log) }}" class="kade-btn kade-btn-outline kade-btn-sm">
                            <i class="ph ph-eye"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-12">
                        <i class="ph ph-clipboard-text text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No audit records found.</p>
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