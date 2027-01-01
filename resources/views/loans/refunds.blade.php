@extends('layouts.app')

@section('title', 'Money to return - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
<x-page-head title="Money to return" subtitle="What borrowers paid above their loans, and deposits and unused insurance of loans that are over. The money is theirs." />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Borrowers waiting" :value="number_format($waiting->count())" hint2="Paid more than they owed" />
    <x-stat-card icon="ph-hand-coins" label="To give back" :value="Money::short($waiting->sum('owed'))" hint2="The money is theirs" />
    <x-stat-card icon="ph-hand-deposit" label="Given back this month" :value="Money::short($month->amount)" :hint2="number_format($month->number).' '.Str::plural('time', (int) $month->number)" />
    <x-stat-card icon="ph-check-circle" label="Given back this year" :value="Money::short($year->amount)" :hint2="number_format($year->number).' '.Str::plural('time', (int) $year->number)" />
</div>

<section class="card mb-4"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Borrower</th><th>Phone</th><th>Loan</th><th class="text-right">To give back</th><th></th></tr></thead>
    <tbody>@forelse($waiting as $row)
        <tr><td><x-person :of="$row['loan']->client" /></td><td>{{ $row['loan']->client?->phone }}</td><td><a href="{{ route('loans.show', $row['loan']) }}#payments" class="text-[#4E5186] hover:underline">{{ $row['loan']->loan_no }}</a>@if($row['kind']) <span class="badge badge-blue">{{ $row['kind'] === 'deposit' ? 'Deposit' : 'Unused insurance' }}</span>@endif</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['owed'], 2) }}</td>
            <td class="text-right"><button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="openModal('refund{{ $row['loan']->id }}{{ $row['kind'] }}')">Give back</button></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-check-circle" title="Nothing to give back" /></td></tr>@endforelse</tbody>
</table></div></section>

@if($refunds->isNotEmpty())
<section class="card">
    <div class="card-header"><h2 class="font-semibold">Given back</h2></div>
    <x-list-tools :rows="$refunds" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Date</th><th>Borrower</th><th>Loan</th><th>Through</th><th class="text-right">Amount</th><th></th></tr></thead>
        <tbody>@foreach($refunds as $refund)
            <tr><td>{{ $refund->paid_on->format('d M Y') }}</td><td><x-person :of="$refund->loan?->client" /></td><td>{{ $refund->loan?->loan_no }}{{ $refund->from_deposit ? ', deposit' : ($refund->from_insurance ? ', unused insurance' : '') }}</td><td>{{ str_replace('_', ' ', $refund->payment_method) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($refund->amount, 2) }}</td>
                <td class="text-right">@if($refund->reversed_at)<span class="badge badge-red" title="{{ $refund->reversal_reason }}">Reversed</span>@else @can('loans.reverse')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#undo form').action = @js(route('loans.refunds.reverse', $refund)); openModal('undo')">Reverse</button>@endcan @endif</td></tr>
        @endforeach</tbody>
    </table></div>
    @if($refunds->hasPages())<div class="px-5 py-4">{{ $refunds->links() }}</div>@endif
</section>
<x-modal id="undo" icon="ph-arrow-counter-clockwise" title="Reverse"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Reason" name="u_reason" required><x-form.input id="u_reason" name="reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'undo', 'label' => 'Reverse'])</form></x-modal>
@endif

@foreach($waiting as $row)
<x-modal id="refund{{ $row['loan']->id }}{{ $row['kind'] }}" icon="ph-hand-coins" title="Give money back" subtitle="{{ $row['loan']->client?->full_name }}, {{ $row['loan']->loan_no }}"><form method="POST" action="{{ route('loans.refunds.store', $row['loan']) }}" class="space-y-4">@csrf @if($row['kind'])<input type="hidden" name="from_{{ $row['kind'] }}" value="1">@endif @include('loans._refund_fields', ['owed' => $row['owed'], 'accounts' => $savings[$row['loan']->client_id] ?? collect()])
    @include('insurer._buttons', ['modal' => 'refund'.$row['loan']->id.$row['kind'], 'label' => 'Give back'])</form></x-modal>
@endforeach
@endsection
