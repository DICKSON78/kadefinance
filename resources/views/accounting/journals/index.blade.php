@extends('layouts.app')

@section('title', 'Journal Entries - FedhaDesk')

@section('content')
@php $badges = ['Draft' => 'amber', 'Posted' => 'green', 'Voided' => 'red']; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Journal Entries" subtitle="Loans, savings, payroll and expenses post here by themselves">
    <x-slot:actions><a href="{{ route('accounting.journals.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New entry</a></x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<div class="flex gap-2 mb-4 overflow-x-auto pb-1">
    @foreach([null => 'All', 'Draft' => 'Waiting to be posted', 'Posted' => 'Posted', 'Voided' => 'Voided'] as $status => $label)
        <a href="{{ route('accounting.journals', array_filter(['status' => $status] + request()->only('from', 'to', 'search'))) }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ (string) request('status') === (string) $status ? 'active' : '' }}">{{ $label }} ({{ number_format($status ? $counts->get($status, 0) : $counts->sum()) }})</a>
    @endforeach
</div>

<section class="card p-4 mb-4">
    <form method="GET" class="grid grid-cols-2 lg:flex lg:flex-wrap items-end gap-3">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <div class="col-span-2 lg:w-72"><label class="form-label" for="search">Number or description</label><x-form.input type="search" id="search" name="search" value="{{ request('search') }}" /></div>
        <div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ request('from') }}" /></div>
        <div><label class="form-label" for="to">To</label><x-form.input type="date" id="to" name="to" value="{{ request('to') }}" /></div>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
        @if(request()->hasAny(['from', 'to', 'search']))<a href="{{ route('accounting.journals') }}" class="kade-btn kade-btn-outline">Clear</a>@endif
    </form>
</section>

<section class="card">
    <x-list-tools :rows="$journals" /><div class="overflow-x-auto">
        <table class="kade-table">
            <thead><tr><th>Date</th><th>Journal</th><th>What for</th><th class="text-right">Lines</th><th class="text-right">Amount (TZS)</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($journals as $journal)
                    <tr>
                        <td class="whitespace-nowrap">{{ $journal->entry_date->format('d M Y') }}</td>
                        <td class="whitespace-nowrap"><a href="{{ route('accounting.journals.show', $journal) }}" class="font-medium text-[#4E5186] hover:underline">{{ $journal->journal_no }}</a></td>
                        <td class="min-w-60">{{ $journal->description }}</td>
                        <td class="text-right tabular-nums">{{ $journal->lines_count }}</td>
                        <td class="text-right tabular-nums font-semibold whitespace-nowrap">{{ number_format($journal->lines_sum_debit ?? 0, 2) }}</td>
                        <td><span class="badge badge-{{ $badges[$journal->status] ?? 'gray' }}">{{ $journal->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="ph-book-open" title="No entries found" subtitle="Try other dates or another status." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($journals->hasPages())<div class="px-5 py-4">{{ $journals->links() }}</div>@endif
</section>
@endsection
