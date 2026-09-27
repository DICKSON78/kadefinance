@extends('layouts.app')

@section('title', 'Journal Entry ' . $journal->journal_no)

@section('content')
@php
    $statusBadge = ['draft' => 'badge-amber', 'approved' => 'badge-green', 'voided' => 'badge-red'];
@endphp
<x-page-head icon="fa-book-open" title="Journal Entry {{ $journal->journal_no }}" subtitle="Accounting journal entry details">
    <x-slot:actions>
        <a href="{{ route('accounting.journals') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i> Back
        </a>
        @if($journal->status === 'draft')
            <form method="POST" action="{{ route('accounting.journals.approve', $journal) }}" class="inline"
                  data-confirm="Approve this journal entry?">
                @csrf
                <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-check"></i> Approve</button>
            </form>
            <form method="POST" action="{{ route('accounting.journals.void', $journal) }}" class="inline"
                  data-confirm="Void this journal entry? Action cannot be undone.">
                @csrf
                <button type="submit" class="kade-btn kade-btn-danger"><i class="fas fa-ban"></i> Void</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    {{-- Hero --}}
    <div class="hero-card mb-6">
        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
            <div class="hero-avatar"><i class="fas fa-book-open"></i></div>
            <div class="flex-1">
                <p class="hero-subtitle mb-1">{{ strtoupper($journal->status) }} JOURNAL ENTRY</p>
                <h2 class="hero-title">{{ $journal->journal_no }}</h2>
                <div class="hero-meta">
                    <span><i class="fas fa-calendar-alt"></i> {{ $journal->entry_date->format('d M Y') }}</span>
                    <span><i class="fas fa-user"></i> {{ $journal->createdBy?->name ?? '—' }}</span>
                    <span><i class="fas fa-quote-left"></i> {{ $journal->description }}</span>
                </div>
            </div>
            <div class="hero-actions flex items-center gap-2">
                <span class="badge {{ $statusBadge[$journal->status] ?? 'badge-gray' }}">{{ ucfirst($journal->status) }}</span>
            </div>
        </div>
    </div>

    {{-- Header Info --}}
    <x-section icon="fa-file-lines" title="Entry Information" subtitle="Posting details for this journal entry">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <div>
                <p class="text-sm text-gray-500">Entry Date</p>
                <p class="font-semibold">{{ $journal->entry_date->format('d M Y') }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Created By</p>
                <p class="font-semibold">{{ $journal->createdBy?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500">Approved By</p>
                <p class="font-semibold">{{ $journal->approvedBy?->name ?? '—' }}</p>
            </div>
        </div>
        <div class="pt-3 border-t border-gray-100">
            <p class="text-sm text-gray-500">Description</p>
            <p class="mt-1">{{ $journal->description }}</p>
        </div>
    </x-section>

    {{-- Journal Lines --}}
    <x-data-card title="Journal Lines" :count="$journal->lines->count()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Account</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th>Memo</th>
                </tr>
            </thead>
            <tbody>
                @forelse($journal->lines as $line)
                    <tr>
                        <td>
                            <span class="font-mono text-sm font-semibold" style="color:#800020;">{{ $line->coa?->code }}</span>
                            <span class="text-gray-700">{{ $line->coa?->name }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ $line->debit > 0 ? number_format($line->debit, 2) : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $line->credit > 0 ? number_format($line->credit, 2) : '—' }}</td>
                        <td class="text-gray-500">{{ $line->memo }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <x-empty icon="fa-table-list" title="No lines found" subtitle="This journal entry has no lines." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                    <td class="p-3 text-right">Totals</td>
                    <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($journal->total_debit, 2) }}</td>
                    <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($journal->total_credit, 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </x-data-card>
</div>
@endsection