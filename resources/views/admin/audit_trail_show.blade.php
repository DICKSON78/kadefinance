@extends('layouts.app')

@section('title', 'Audit Detail - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-clipboard-list"></i>
        </div>
        <div>
            <h1>Audit Detail</h1>
            <p class="subtitle">{{ $log->entity_type }} #{{ $log->entity_id }} — {{ $log->summary }}</p>
        </div>
    </div>
    <a href="{{ route('admin.audit') }}" class="kade-btn kade-btn-outline">
        <i class="fas fa-arrow-left"></i>
        <span>Back to Audit Trail</span>
    </a>
</div>

<!-- Metadata -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="card p-5">
        <p class="text-xs uppercase tracking-wider text-gray-400 mb-1">User</p>
        <p class="font-semibold text-gray-900">{{ $log->username ?? ($log->user?->name ?? '—') }}</p>
    </div>
    <div class="card p-5">
        <p class="text-xs uppercase tracking-wider text-gray-400 mb-1">Action</p>
        <span class="badge badge-green">{{ $log->action }}</span>
    </div>
    <div class="card p-5">
        <p class="text-xs uppercase tracking-wider text-gray-400 mb-1">Timestamp</p>
        <p class="font-semibold text-gray-900">{{ $log->created_at?->format('d M Y H:i:s') }}</p>
    </div>
    <div class="card p-5">
        <p class="text-xs uppercase tracking-wider text-gray-400 mb-1">IP Address</p>
        <p class="font-semibold text-gray-900">{{ $log->ip_address ?? '—' }}</p>
    </div>
</div>

<!-- Field Changes -->
<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Field Changes</h3>
        @if($log->user_agent)
            <span class="text-xs text-gray-400 max-w-xs truncate">{{ $log->user_agent }}</span>
        @endif
    </div>
    <div class="overflow-x-auto">
        @php
            $old = collect($log->old_values);
            $new = collect($log->new_values);
            $keys = $old->keys()->merge($new->keys())->unique()->sort()->values();
        @endphp
        @if($keys->isEmpty())
            <div class="text-center py-12 text-gray-400">No field-level data recorded for this action.</div>
        @else
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Field</th>
                        <th>Old Value</th>
                        <th>New Value</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($keys as $key)
                        @if(in_array($key, ['id', 'user_id', 'created_at', 'updated_at', 'institution_id'])) @continue @endif
                        @php
                            $o = $old->get($key);
                            $n = $new->get($key);
                            $changed = (string) $o !== (string) $n;
                            $fmt = fn($v) => is_array($v) || is_null($v) ? '—' : $v;
                        @endphp
                        @if(!$changed && ($key === 'is_active')) @php $changed = true; @endphp @endif
                        <tr class="{{ $changed ? 'bg-yellow-50' : '' }}">
                            <td class="font-semibold text-gray-700">{{ ucwords(str_replace('_', ' ', $key)) }}</td>
                            <td class="text-gray-500">{{ $fmt($o) }}</td>
                            <td class="text-gray-900">
                                @if($changed)
                                    <span class="inline-flex items-center gap-1 font-semibold" style="color:#800020;">
                                        <i class="fas fa-arrow-right text-xs"></i> {{ $fmt($n) }}
                                    </span>
                                @else
                                    {{ $fmt($n) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
@endsection