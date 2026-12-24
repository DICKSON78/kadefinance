@extends('layouts.app')

@section('title', 'Accounting Periods - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="ph-calendar-blank" title="Accounting Periods" subtitle="Open, close and lock accounting periods">
    <x-slot:actions>
        <form method="POST" action="{{ route('accounting.periods.current') }}">
            @csrf
            <button type="submit" class="kade-btn kade-btn-gold">
                <i class="ph ph-calendar-check"></i>
                <span>Create Current Period</span>
            </button>
        </form>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('periodModal')">
            <i class="ph ph-plus"></i>
            <span>New Period</span>
        </button>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    @if($currentPeriod)
    <div class="card" style="border-left: 4px solid #3b82f6;">
        <div class="card-body flex items-center gap-3 text-sm">
            <i class="ph ph-info text-blue-500"></i>
            <div>
                <strong>Current open period:</strong>
                {{ $currentPeriod->name }}
                ({{ $currentPeriod->start_date?->format('d M Y') }} to {{ $currentPeriod->end_date?->format('d M Y') }})
            </div>
        </div>
    </div>
    @else
    <div class="card" style="border-left: 4px solid #8387B7;">
        <div class="card-body flex items-center gap-3 text-sm text-amber-700">
            <i class="ph ph-warning" style="color:#6E72A8;"></i>
            <div>No open period covers the current month. Click <strong>Create Current Period</strong> to open {{ now()->format('F Y') }}.</div>
        </div>
    </div>
    @endif

    <x-data-card title="Accounting Periods" :count="$periods->count()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Status</th>
                    <th>Notes</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($periods as $period)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $period->name }}</td>
                    <td class="text-gray-500">{{ $period->start_date?->format('d M Y') }}</td>
                    <td class="text-gray-500">{{ $period->end_date?->format('d M Y') }}</td>
                    <td>
                        @php
                            $map = ['Open' => 'green', 'Closed' => 'amber', 'Locked' => 'gray'];
                        @endphp
                        <span class="badge badge-{{ $map[$period->status] ?? 'gray' }}">{{ $period->status }}</span>
                    </td>
                    <td class="text-gray-500">{{ $period->notes ?? '—' }}</td>
                    <td>
                        <div class="flex items-center justify-end gap-1.5">
                            <form method="POST" action="{{ route('accounting.periods.close', $period) }}" data-confirm="Close {{ $period->name }}?">
                                @csrf
                                <button type="submit" class="kade-icon-btn kade-icon-btn-amber {{ $period->status === 'Open' ? '' : 'opacity-40 pointer-events-none' }}" title="Close">
                                    <i class="ph ph-lock-simple-open"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('accounting.periods.lock', $period) }}" data-confirm="Lock {{ $period->name }}?">
                                @csrf
                                <button type="submit" class="kade-icon-btn kade-icon-btn-gray {{ $period->status === 'Closed' ? '' : 'opacity-40 pointer-events-none' }}" title="Lock">
                                    <i class="ph ph-lock-simple"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('accounting.periods.open', $period) }}" data-confirm="Reopen {{ $period->name }}?">
                                @csrf
                                <button type="submit" class="kade-icon-btn kade-icon-btn-blue {{ $period->status === 'Open' ? 'opacity-40 pointer-events-none' : '' }}" title="Reopen">
                                    <i class="ph ph-arrow-counter-clockwise"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6">
                        <x-empty icon="ph-calendar-blank" title="No accounting periods" subtitle="Create one to begin tracking." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>
</div>

<!-- New Period Modal -->
<x-modal id="periodModal" icon="ph-calendar-plus" title="New Accounting Period" subtitle="Define a new accounting period">
    <form method="POST" action="{{ route('accounting.periods.store') }}" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Period Name <span class="req">*</span></label>
            <x-form.input type="text" name="name" required placeholder="e.g., {{ now()->format('F Y') }}" />
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="form-label">Start Date <span class="req">*</span></label>
                <x-form.input type="date" name="start_date" required />
            </div>
            <div>
                <label class="form-label">End Date <span class="req">*</span></label>
                <x-form.input type="date" name="end_date" required />
            </div>
        </div>
        <div>
            <label class="form-label">Notes</label>
            <x-form.textarea name="notes" rows="2"></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
            <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('periodModal')">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Create Period</button>
        </div>
    </form>
</x-modal>
@endsection