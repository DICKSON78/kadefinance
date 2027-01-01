@extends('layouts.app')

@section('title', 'General Ledger - FedhaDesk')

@section('content')
@php
    $dates = array_filter(['from' => $from, 'to' => $to, 'branch' => $branch?->id]);
    // An empty side shows a dash, so the eye follows the column down.
    $figure = fn (float $amount) => new \Illuminate\Support\HtmlString(round($amount, 2) == 0 ? '<span class="nil">–</span>' : number_format($amount, 2));
    $day = fn (string $date) => \Carbon\Carbon::parse($date)->format('d M Y');
    $label = $from ? $day($from).' to '.$day($to) : 'Up to '.$day($to);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="General Ledger" subtitle="Choose an account to see its entries">
    @if($account)
        <x-slot:actions><a href="{{ route('accounting.ledger', $dates) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> All accounts</a></x-slot:actions>
    @endif
</x-page-head>

<x-date-filter route="accounting.ledger" :from="$from" :to="$to" :keep="['coa_id', 'branch']">
    <div class="col-span-2 lg:w-72">
        <label class="form-label" for="coa_id">Account</label>
        <x-form.select id="coa_id" name="coa_id">
            <option value="">All accounts</option>
            @foreach($allAccounts as $item)<option value="{{ $item->id }}" @selected($account?->id === $item->id)>{{ $item->code }} {{ $item->name }}</option>@endforeach
        </x-form.select>
    </div>
    @include('accounting._branch_filter')
</x-date-filter>

<x-statement :title="$account?->name ?? 'General Ledger'" :period="$account ? 'Account '.$account->code.', '.$label : $label">
    <x-slot:actions><a href="{{ route('accounting.ledger', array_filter(['coa_id' => $account?->id]) + $dates + ['export' => 'csv']) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> CSV</a></x-slot:actions>
    @if($account)
        <table class="invoice-lines">
            <thead><tr><th>Date</th><th>Journal</th><th>What for</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
            <tbody>
                <tr class="is-total"><td></td><td></td><td>Opening balance</td><td></td><td></td><td class="num">{{ number_format($account->opening, 2) }}</td></tr>
                @foreach($lines as $line)
                    <tr>
                        <td>{{ $line->journal->entry_date->format('d M Y') }}</td>
                        <td><a href="{{ route('accounting.journals.show', $line->journal) }}">{{ $line->journal->journal_no }}</a></td>
                        <td class="wrap">{{ $line->memo ?: $line->journal->description }}</td>
                        <td class="num">{{ $figure((float) $line->debit) }}</td>
                        <td class="num">{{ $figure((float) $line->credit) }}</td>
                        <td class="num">{{ number_format($line->running, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="is-grand"><td></td><td></td><td>Closing balance</td><td class="num">{{ number_format($account->debits, 2) }}</td><td class="num">{{ number_format($account->credits, 2) }}</td><td class="num">{{ number_format($account->closing, 2) }}</td></tr></tfoot>
        </table>
    @else
        <table class="invoice-lines">
            <thead><tr><th class="w-28">Code</th><th>Account</th><th class="num">Opening</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Closing</th></tr></thead>
            <tbody>
                @forelse($accounts->groupBy('type') as $type => $rows)
                    <tr class="is-section"><td colspan="6">{{ ['Asset' => 'Assets', 'Liability' => 'Liabilities', 'Expense' => 'Expenses'][$type] ?? $type }}</td></tr>
                    @foreach($rows as $row)
                        <tr>
                            <td>{{ $row->code }}</td>
                            <td class="wrap"><a href="{{ route('accounting.ledger', ['coa_id' => $row->id] + $dates) }}">{{ $row->name }}</a></td>
                            <td class="num">{{ $figure((float) $row->opening) }}</td>
                            <td class="num">{{ $figure((float) $row->debits) }}</td>
                            <td class="num">{{ $figure((float) $row->credits) }}</td>
                            <td class="num font-medium">{{ $figure((float) $row->closing) }}</td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="6"><x-empty icon="ph-book-open" title="Nothing posted" subtitle="No journals were posted up to this date." /></td></tr>
                @endforelse
            </tbody>
            @if($accounts->isNotEmpty())
                <tfoot><tr class="is-grand"><td></td><td>Posted in the period</td><td></td><td class="num">{{ number_format($accounts->sum('debits'), 2) }}</td><td class="num">{{ number_format($accounts->sum('credits'), 2) }}</td><td></td></tr></tfoot>
            @endif
        </table>
    @endif
</x-statement>
@endsection
