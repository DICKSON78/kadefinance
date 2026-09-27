@extends('layouts.app')

@section('title', 'Journal Entries')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-book-open" title="Journal Entries" subtitle="Posted accounting journal entries">
    <x-slot:actions>
        <a href="{{ route('accounting.journals.create') }}" class="kade-btn kade-btn-gold">
            <i class="fas fa-plus"></i> New Journal Entry
        </a>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    {{-- Filters --}}
    <div class="filter-bar">
        <form method="GET" action="{{ route('accounting.journals') }}" class="flex flex-wrap items-end gap-4">
            <div class="flex-1 min-w-[160px]">
                <label class="form-label">From Date</label>
                <x-form.input type="date" name="from" value="{{ request('from') }}" />
            </div>
            <div class="flex-1 min-w-[160px]">
                <label class="form-label">To Date</label>
                <x-form.input type="date" name="to" value="{{ request('to') }}" />
            </div>
            <div class="flex-1 min-w-[160px]">
                <label class="form-label">Status</label>
                <x-form.select name="status">
                    <option value="">All Statuses</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Approved</option>
                    <option value="voided" {{ request('status') === 'voided' ? 'selected' : '' }}>Voided</option>
                </x-form.select>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-filter"></i> Filter</button>
            @if(request()->hasAny(['from', 'to', 'status']))
                <a href="{{ route('accounting.journals') }}" class="kade-btn kade-btn-outline">Clear</a>
            @endif
        </form>
    </div>

    {{-- Journal Table --}}
    <x-data-card title="Journal Entries" :count="$journals->total()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Journal No</th>
                    <th>Entry Date</th>
                    <th>Description</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th class="text-center">Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($journals as $journal)
                    <tr>
                        <td class="font-mono font-semibold">
                            <a href="{{ route('accounting.journals.show', $journal) }}" class="hover:underline" style="color:#800020;">
                                {{ $journal->journal_no }}
                            </a>
                        </td>
                        <td>{{ $journal->entry_date->format('d M Y') }}</td>
                        <td class="max-w-xs truncate">{{ $journal->description }}</td>
                        <td class="text-right tabular-nums">{{ number_format($journal->total_debit, 2) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($journal->total_credit, 2) }}</td>
                        <td class="text-center">
                            @php
                                $statusBadge = ['draft' => 'badge-amber', 'approved' => 'badge-green', 'voided' => 'badge-red'];
                            @endphp
                            <span class="badge {{ $statusBadge[$journal->status] ?? 'badge-gray' }}">
                                {{ ucfirst($journal->status) }}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('accounting.journals.show', $journal) }}"
                                   class="kade-icon-btn kade-icon-btn-brand" title="View">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <x-empty icon="fa-book-open" title="No journal entries found" subtitle="Journal entries will appear here once created." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <x-slot:footer>
            <div class="px-6 py-4">{{ $journals->withQueryString()->links() }}</div>
        </x-slot:footer>
    </x-data-card>
</div>
@endsection