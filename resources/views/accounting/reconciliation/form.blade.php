@extends('layouts.app')

@section('title', 'Reconciliation - FedhaDesk')

@section('content')
@php
    $amounts = $items->mapWithKeys(fn ($line) => [$line->id => $line->moved()]);
    $day = fn (string $date) => \Carbon\Carbon::parse($date)->format('d M Y');
@endphp
<x-page-head title="{{ $recon ? 'Edit reconciliation' : 'New reconciliation' }}" subtitle="Tick what appears on the statement. The difference must come to zero." back="1" backUrl="{{ route('accounting.reconciliation.index') }}" />

@unless($recon)
    <section class="card p-4 mb-4">
        <form data-manual method="GET" action="{{ route('accounting.reconciliation.create') }}" class="grid grid-cols-2 lg:flex items-end gap-3">
            <div class="col-span-2 lg:w-72"><label class="form-label" for="coa_id">Account</label>
                <x-form.select id="coa_id" name="coa_id">@foreach($accounts as $account)<option value="{{ $account->id }}" @selected($coaId == $account->id)>{{ $account->name }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="started_at">From</label><x-form.input type="date" id="started_at" name="started_at" value="{{ $startedAt }}" /></div>
            <div><label class="form-label" for="ended_at">To</label><x-form.input type="date" id="ended_at" name="ended_at" value="{{ $endedAt }}" /></div>
            <button type="submit" class="kade-btn kade-btn-outline">Load entries</button>
        </form>
    </section>
@endunless

<form method="POST" action="{{ $recon ? route('accounting.reconciliation.update', $recon) : route('accounting.reconciliation.store') }}" class="grid xl:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start"
      x-data="{
          amounts: @js((object) $amounts->all()),
          cleared: @js($clearedIds->map(fn ($id) => (string) $id)->all()),
          closing: @js((string) old('closing_balance', $recon?->closing_balance ?? $statementBalance ?? '')),
          get ticked() { return this.cleared.reduce((sum, id) => sum + (this.amounts[id] || 0), 0) },
          get gap() { return Math.round(((parseFloat(this.closing) || 0) - {{ $opening }} - this.ticked) * 100) / 100 },
          money(amount) { return amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
      }">
    @csrf
    @if($recon) @method('PUT') @endif
    <input type="hidden" name="coa_id" value="{{ $coaId }}">
    <input type="hidden" name="started_at" value="{{ $startedAt }}">
    <input type="hidden" name="ended_at" value="{{ $endedAt }}">

    <section class="card min-w-0">
        <div class="card-header">
            <div><h2 class="font-semibold">{{ $accounts->firstWhere('id', $coaId)?->name ?? 'Account' }}</h2><p class="text-sm text-gray-500">{{ $day($startedAt) }} to {{ $day($endedAt) }}</p></div>
            @if($items->isNotEmpty())<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="cleared = cleared.length === {{ $items->count() }} ? @js(array_map(strval(...), $matched)) : Object.keys(amounts)" x-text="cleared.length === {{ $items->count() }} ? 'Untick all' : 'Tick all'"></button>@endif
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead><tr><th></th><th>Date</th><th>Journal</th><th>What for</th><th class="text-right">In</th><th class="text-right">Out</th></tr></thead>
                <tbody>
                    @forelse($items as $line)
                        <tr>
                            <td>@if(in_array($line->id, $matched, true))<i class="ph-fill ph-check-circle text-green-700 text-lg" title="Joined to a line of the statement"></i>@else<input type="checkbox" name="cleared[]" value="{{ $line->id }}" x-model="cleared" class="size-4 accent-[#5F6299]" aria-label="On the statement">@endif</td>
                            <td class="whitespace-nowrap">{{ $line->journal->entry_date->format('d M Y') }}</td>
                            <td class="whitespace-nowrap">{{ $line->journal->journal_no }}</td>
                            <td class="min-w-52">{{ $line->journal->description }}</td>
                            <td class="text-right tabular-nums whitespace-nowrap">{{ $line->moved() > 0 ? number_format($line->moved(), 2) : '' }}</td>
                            <td class="text-right tabular-nums whitespace-nowrap">{{ $line->moved() < 0 ? number_format(-$line->moved(), 2) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="ph-list-checks" title="No entries" subtitle="Nothing was posted to this account between these dates." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <aside class="card p-5 xl:sticky xl:top-20 space-y-4">
        <div><label class="form-label" for="closing_balance">Closing balance on the statement <span class="req">*</span></label><x-form.input type="number" step="0.01" id="closing_balance" name="closing_balance" x-model="closing" required /></div>
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-gray-600">Balance to start from</dt><dd class="tabular-nums font-medium">{{ number_format($opening, 2) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-gray-600">Seen by the bank</dt><dd class="tabular-nums font-medium" x-text="money(ticked)"></dd></div>
            <div class="flex justify-between gap-4 border-y border-[#C9CDE0] py-3 text-base font-semibold"><dt>Difference</dt><dd class="tabular-nums" :class="closing !== '' && (gap === 0 ? 'text-green-700' : 'text-red-700')" x-text="closing === '' ? '—' : money(gap)"></dd></div>
        </dl>
        <div class="flex justify-between gap-4 text-sm"><span class="text-gray-600">In the books, not seen by the bank yet</span><span class="tabular-nums font-medium" x-text="money(Object.values(amounts).reduce((sum, amount) => sum + amount, 0) - ticked)"></span></div>
        @if($unexplained)<div class="notice notice-warning"><span><a class="underline" href="{{ route('accounting.reconciliation.lines', $coaId) }}">{{ $unexplained }} {{ Str::plural('line', $unexplained) }} of the bank</a> {{ $unexplained === 1 ? 'is' : 'are' }} not explained yet. It cannot be finished before that.</span></div>
        @else<p class="text-sm text-gray-600" x-show="closing !== '' && gap === 0">The books agree with the statement.</p>@endif
        <button type="submit" class="kade-btn kade-btn-primary w-full" x-text="closing !== '' && gap === 0 && ! {{ $unexplained }} ? 'Finish' : 'Save for later'">Save</button>
    </aside>
</form>
@endsection
