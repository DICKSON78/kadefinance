@extends('layouts.app')

@section('title', 'Till of '.$session->user?->name.' - FedhaDesk')

@section('content')
<x-page-head :title="'Till of '.e($session->user?->name)" :subtitle="$session->opened_at->format('d M Y, H:i').' to '.($session->closed_at?->format('d M Y, H:i') ?? 'now')" :backUrl="route('accounting.till')">
    <x-slot:actions>
        @unless($session->closed_at)<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('moveCash')"><i class="ph ph-vault"></i> Safe</button>@endunless
        @if($session->closed_at && ! $session->reviewed_at && $session->user_id !== auth()->id() && auth()->user()->can('till.review'))
            <form method="POST" action="{{ route('accounting.till.review', $session) }}">@csrf<button class="kade-btn kade-btn-primary"><i class="ph ph-seal-check"></i> Mark as checked</button></form>
        @endif
    </x-slot:actions>
</x-page-head>
<x-hero :of="$session->user" :title="$session->user?->name ?? 'Cashier'" over="Cashier" :status="$session->closed_at ? 'Closed' : 'Open'" :tone="$session->closed_at ? 'gray' : 'green'" :facts="[['ph-clock', 'Opened '.$session->opened_at->format('d M Y H:i')], ['ph-phone', $session->user?->phone]]" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-lock-key-open" label="Started with" :value="'TZS '.number_format($session->opening_amount)" hint2="Money at opening" />
    <x-stat-card icon="ph-arrow-down-left" label="Cash in" :value="'TZS '.number_format($lines->sum('debit'))" hint2="Received by this till" />
    <x-stat-card icon="ph-arrow-up-right" label="Cash out" :value="'TZS '.number_format($lines->sum('credit'))" hint2="Paid out by this till" />
    <x-stat-card icon="ph-scales" :label="$session->closed_at ? 'Counted' : 'Should hold'" :value="'TZS '.number_format($session->counted_amount ?? $expected)" :hint2="$session->closed_at ? ($session->difference == 0 ? 'Matches' : 'Difference TZS '.number_format($session->difference)) : null" />
</div>

@if($session->note)<p class="card p-4 mb-4 text-sm"><i class="ph ph-note-pencil"></i> {{ $session->note }}</p>@endif

@if($session->safeMovements->isNotEmpty())
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Between the safe and the drawer</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Time</th><th>By</th><th>Note</th><th class="text-right">Into the drawer</th><th class="text-right">To the safe</th></tr></thead><tbody>
    @foreach($session->safeMovements as $move)<tr><td>{{ $move->created_at->format('d M, H:i') }}</td><td>{{ $move->maker?->name }}</td><td>{{ $move->note }}</td><td class="text-right tabular-nums">{{ $move->amount > 0 ? number_format($move->amount) : '' }}</td><td class="text-right tabular-nums">{{ $move->amount < 0 ? number_format(-$move->amount) : '' }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
@unless($session->closed_at)
<x-modal id="moveCash" icon="ph-vault" title="Between the safe and the drawer"><form method="POST" action="{{ route('accounting.till.move', $session) }}" class="space-y-4">@csrf
    <x-field label="Which way" name="way" required><x-form.select id="way" name="way"><option value="in">From the safe into the drawer</option><option value="out">From the drawer to the safe</option></x-form.select></x-field>
    <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="any" required /></x-field>
    <x-field label="Note" name="note"><x-form.input id="note" name="note" maxlength="255" /></x-field>@include('insurer._buttons', ['modal' => 'moveCash', 'label' => 'Save'])</form></x-modal>
@endunless

<section class="card">
    <div class="card-header"><h2 class="font-semibold">Movements</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Time</th><th>What</th><th>Journal</th><th class="text-right">In</th><th class="text-right">Out</th></tr></thead>
            <tbody>
                @forelse($lines as $line)
                    <tr><td>{{ $line->journal->created_at?->format('d M, H:i') }}</td><td class="!whitespace-normal min-w-48">{{ $line->journal->description }}</td><td>{{ $line->journal->journal_no }}</td><td class="text-right tabular-nums">{{ $line->debit > 0 ? number_format($line->debit) : '' }}</td><td class="text-right tabular-nums">{{ $line->credit > 0 ? number_format($line->credit) : '' }}</td></tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="ph-money" title="No cash moved" subtitle="Payments and withdrawals in cash appear here by themselves." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
