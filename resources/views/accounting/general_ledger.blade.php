@extends('layouts.app')

@section('title', 'General Ledger - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-book-open" title="General Ledger" subtitle="Per-account transactions with running balances · Posted journals only">
    <x-slot:actions>
        <a href="{{ route('accounting.ledger', ['coa_id' => $coaId, 'from' => $from, 'to' => $to, 'export' => 'csv']) }}"
            class="kade-btn kade-btn-outline"><i class="fas fa-file-csv"></i> CSV</a>
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<div class="filter-bar mb-6">
    <form method="GET" action="{{ route('accounting.ledger') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
            <label class="form-label">Account</label>
            <x-form.select name="coa_id">
                <option value="">All accounts</option>
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected($coaId == $account->id)>{{ $account->code }} — {{ $account->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">From</label>
            <x-form.input type="date" name="from" value="{{ $from }}" />
        </div>
        <div>
            <label class="form-label">To</label>
            <x-form.input type="date" name="to" value="{{ $to }}" />
        </div>
        <div class="flex items-end">
            <button type="submit" class="kade-btn"><i class="fas fa-filter"></i> Apply</button>
        </div>
    </form>
</div>

<div class="space-y-6">
    @forelse($coas as $block)
        @php $balanceColor = abs($block->closing) < 0.001 ? 'text-gray-500' : (($block->closing < 0) ? 'text-red-600' : 'text-green-700'); @endphp
        <x-section icon="fa-book" :title="$block->coa->code.' — '.$block->coa->name" :subtitle="$block->coa->type.' ('.$block->coa->normal_balance.')'">
            <x-slot:actions>
                <div class="flex items-center gap-4 text-sm">
                    <span class="text-gray-500">Opening: <strong class="tabular-nums">{{ number_format($block->opening, 2) }}</strong></span>
                    <span class="{{ $balanceColor }}">Closing: <strong class="tabular-nums">{{ number_format($block->closing, 2) }}</strong></span>
                </div>
            </x-slot:actions>
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Date</th><th>Journal No</th><th>Memo</th>
                        <th class="text-right">Debit</th><th class="text-right">Credit</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($block->rows as $row)
                        <tr>
                            <td class="whitespace-nowrap">{{ $row->date }}</td>
                            <td class="font-semibold" style="color:#800020;">{{ $row->journal_no }}</td>
                            <td>{{ $row->memo }}</td>
                            <td class="text-right tabular-nums">{{ $row->debit ? number_format($row->debit, 2) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $row->credit ? number_format($row->credit, 2) : '—' }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($row->running, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-empty icon="fa-book-open" title="No posted transactions" subtitle="No posted transactions in range for this account." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                        <td colspan="5" class="p-3 text-right text-gray-500">Closing balance</td>
                        <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($block->closing, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </x-section>
    @empty
        <div class="card">
            <div class="card-body">
                <x-empty icon="fa-book-open" title="No account activity" subtitle="No account activity found for the selected filters." />
            </div>
        </div>
    @endforelse
</div>

<style media="print">.kade-btn { display: none; }</style>
@endsection