@extends('layouts.app')
@section('title', 'Bank reconciliation - FedhaDesk')
@section('content')
@php use App\Support\Money; $open = $accounts->sum(fn ($row) => $row['open']?->entries ?? 0); $behind = $accounts->filter(fn ($row) => ! $row['last'] || $row['last']->ended_at->lt(today()->subDays(35))); @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Bank reconciliation" subtitle="Bring in the statement of the bank or network, and explain every line that the books do not have">
    <x-slot:actions><a href="{{ route('accounting.reconciliation.create') }}" class="kade-btn kade-btn-outline"><i class="ph ph-check-square"></i> New reconciliation</a><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('bringStatement')"><i class="ph ph-upload-simple"></i> Bring in a statement</button></x-slot:actions>
</x-page-head>
<x-stat-cards :cards="[
    ['ph-vault', 'In the books', Money::short($accounts->sum('balance')), 'In '.$accounts->count().' accounts'],
    ['ph-check-circle', 'Agree with the bank', $accounts->count() - $behind->count().' of '.$accounts->count(), 'Checked within the last 35 days'],
    ['ph-question', 'Not explained', number_format($open), $open ? Money::short($accounts->sum(fn ($row) => $row['open']?->amount ?? 0)).' on the statements' : 'Every line of the bank is explained'],
    ['ph-users', 'Waiting for a second look', number_format($recons->where('reconciled', true)->whereNull('checked_at')->count()), 'Not checked by another person'],
]" />
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Accounts</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-bank">Account</th><th class="text-right">In the books (TZS)</th><th>Agrees up to</th><th>On the statement, not in the books</th><th></th></tr></thead><tbody>
    @forelse($accounts as $row)<tr><td class="font-medium">{{ $row['account']->name }}</td><td class="text-right tabular-nums font-semibold {{ $row['balance'] < 0 ? 'text-red-700' : '' }}">{{ number_format($row['balance'], 2) }}</td><td>@if($row['last'])<span class="badge badge-{{ $row['last']->ended_at->lt(today()->subDays(35)) ? 'amber' : 'green' }}">{{ $row['last']->ended_at->format('d M Y') }}</span>@else<span class="badge badge-red">Never checked</span>@endif</td>
        <td>@if($row['open'])<a class="font-medium text-red-700 hover:underline" href="{{ route('accounting.reconciliation.lines', $row['account']) }}">{{ $row['open']->entries }} {{ Str::plural('line', $row['open']->entries) }}, TZS {{ number_format($row['open']->amount) }}</a>@else None @endif</td>
        <td class="text-right"><a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('accounting.reconciliation.create', ['coa_id' => $row['account']->id]) }}">Reconcile</a></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-vault" title="No account holds money yet" subtitle="Put money in at Money Accounts first." /></td></tr>@endforelse
</tbody></table></div></section>
@if($statements->isNotEmpty())<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Statements brought in</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-file-csv">File</th><th>Account</th><th>Dates</th><th class="text-right">Lines</th><th class="text-right">Balance at the end</th><th>Explained</th></tr></thead><tbody>
    @foreach($statements as $statement)<tr><td class="font-medium">{{ $statement->name }}</td><td>{{ $statement->coa?->name }}</td><td>{{ $statement->starts_on->format('d M') }} to {{ $statement->ends_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ $statement->lines_count }}</td><td class="text-right tabular-nums">{{ $statement->closing_balance === null ? '—' : number_format($statement->closing_balance, 2) }}</td><td><a href="{{ route('accounting.reconciliation.lines', $statement->coa_id) }}" class="badge badge-{{ $statement->open_count ? 'amber' : 'green' }}">{{ $statement->open_count ? $statement->open_count.' left' : 'All' }}</a></td></tr>@endforeach
</tbody></table></div></section>@endif
<section class="card"><div class="card-header"><h2 class="font-semibold">Past reconciliations</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-handshake">Account</th><th>Dates</th><th class="text-right">Opening</th><th class="text-right">Seen by the bank</th><th class="text-right">Statement</th><th class="text-right">Not seen yet</th><th class="text-right">Difference</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($recons as $recon)<tr>
        <td class="font-medium">{{ $recon->coa?->name }}<span class="block text-xs font-normal text-gray-600">{{ $recon->preparer?->name }}</span></td><td>{{ $recon->started_at->format('d M') }} to {{ $recon->ended_at->format('d M Y') }}</td>
        <td class="text-right tabular-nums">{{ number_format($recon->opening_balance, 2) }}</td><td class="text-right tabular-nums">{{ number_format($recon->cleared_amount, 2) }}</td><td class="text-right tabular-nums">{{ number_format($recon->closing_balance, 2) }}</td><td class="text-right tabular-nums">{{ number_format($recon->waiting_amount, 2) }}</td>
        <td class="text-right tabular-nums font-semibold {{ $recon->difference == 0 ? '' : 'text-red-700' }}">{{ number_format($recon->difference, 2) }}</td>
        <td><span class="badge badge-{{ $recon->checked_at ? 'green' : ($recon->reconciled ? 'blue' : 'amber') }}">{{ $recon->checked_at ? 'Checked' : ($recon->reconciled ? 'Agrees' : 'Not finished') }}</span>@if($recon->checked_at)<span class="block text-xs text-gray-600">{{ $recon->checker?->name }}, {{ $recon->checked_at->format('d M Y') }}</span>@endif</td>
        <td><div class="flex justify-end gap-1.5">@unless($recon->checked_at)
            @if($recon->reconciled && $recon->prepared_by !== auth()->id())<form method="POST" action="{{ route('accounting.reconciliation.check', $recon) }}" data-confirm="Did you compare it with the statement of the bank? It can no longer change after this.">@csrf<button class="kade-btn kade-btn-primary kade-btn-xs">Check</button></form>@endif
            <a href="{{ route('accounting.reconciliation.edit', $recon) }}" class="kade-icon-btn kade-icon-btn-brand" title="Open" aria-label="Open"><i class="ph ph-pencil-simple"></i></a>
            <form method="POST" action="{{ route('accounting.reconciliation.destroy', $recon) }}">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete" aria-label="Delete" data-confirm="Delete this reconciliation? The journals stay as they are."><i class="ph ph-trash"></i></button></form>@endunless</div></td></tr>
    @empty<tr><td colspan="9"><x-empty icon="ph-handshake" title="Nothing reconciled yet" subtitle="Take the bank statement for last month and start with the bank account." /></td></tr>@endforelse
</tbody></table></div></section>
<x-modal id="bringStatement" icon="ph-upload-simple" title="Bring in a statement" subtitle="From the bank, M-Pesa, Mixx, Airtel Money or any other"><form method="POST" action="{{ route('accounting.reconciliation.import') }}" enctype="multipart/form-data" class="space-y-4">@csrf
    <x-field label="Account" name="st_coa" required><x-form.select id="st_coa" name="coa_id" required><option value="">Choose</option>@foreach($choices as $account)<option value="{{ $account->id }}" @selected(old('coa_id') == $account->id)>{{ $account->name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Statement (CSV)" name="st_file" required hint="Save the Excel file of the bank as CSV. The columns are found by their names: date, details, reference, money in, money out, balance."><input type="file" id="st_file" name="file" accept=".csv,.txt" class="kade-input" required></x-field>
    @include('insurer._buttons', ['modal' => 'bringStatement', 'label' => 'Read it'])</form></x-modal>
@endsection
