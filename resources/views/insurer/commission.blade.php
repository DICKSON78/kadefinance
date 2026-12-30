@extends('layouts.app')

@section('title', 'Commission - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<div x-data="{ row: {} }">
    <x-page-head title="Commission" subtitle="It becomes payable as the customer pays the premium" />
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-hand-coins" label="To pay now" :value="Money::short($accounts->sum('payable'))" hint2="Its premium is received" />
        <x-stat-card icon="ph-hourglass-medium" label="Waiting for premium" :value="Money::short($accounts->sum('waiting'))" hint2="Paid when customers pay" />
        <x-stat-card icon="ph-check-circle" label="Paid" :value="Money::short($accounts->sum('paid'))" hint2="Since the start" />
        <x-stat-card icon="ph-money" label="Premium they brought" :value="Money::short($accounts->sum('premium'))" hint2="All agents and brokers" />
    </div>
    <section class="card mb-4"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Agent or broker</th><th class="text-right">Policies</th><th class="text-right">Premium</th><th class="text-right">Commission</th><th class="text-right">Waiting for premium</th><th class="text-right">Paid</th><th class="text-right">To pay now</th><th></th></tr></thead>
        <tbody>@forelse($accounts as $row)
            <tr><td><span class="font-medium">{{ $row['intermediary']->name }}</span><span class="block text-xs text-gray-600">{{ $row['intermediary']->kind }}</span></td><td class="text-right tabular-nums">{{ $row['policies'] }}</td><td class="text-right tabular-nums">{{ number_format($row['premium']) }}</td><td class="text-right tabular-nums">{{ number_format($row['earned']) }}</td><td class="text-right tabular-nums">{{ number_format($row['waiting']) }}</td><td class="text-right tabular-nums">{{ number_format($row['paid']) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['payable']) }}</td>
            <td class="text-right">@if($row['payable'] > 0)<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="row = @js(['id' => $row['intermediary']->id, 'name' => $row['intermediary']->name, 'payable' => $row['payable'], 'tax' => (float) $row['intermediary']->withholding_rate]); document.getElementById('com_amount').value = row.payable; openModal('payCommission')">Pay</button>@endif</td></tr>
        @empty<tr><td colspan="8"><x-empty icon="ph-hand-coins" title="No agents or brokers yet" /></td></tr>@endforelse</tbody>
    </table></div></section>
    <section class="card"><div class="card-header"><h2 class="font-semibold">Paid commission</h2></div><x-list-tools :rows="$payments" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Number</th><th>To</th><th>Date</th><th class="text-right">Commission</th><th class="text-right">Tax held back</th><th class="text-right">Sent</th></tr></thead>
        <tbody>@forelse($payments as $row)<tr><td>{{ $row->settlement_no }}<span class="block text-xs text-gray-600">{{ $row->reference }}</span></td><td>{{ $row->intermediary->name }}</td><td>{{ $row->settled_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($row->amount) }}</td><td class="text-right tabular-nums">{{ number_format($row->withholding) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->amount - $row->withholding) }}</td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-receipt" title="Nothing paid yet" /></td></tr>@endforelse</tbody>
    </table></div>@if($payments->hasPages())<div class="p-4">{{ $payments->links() }}</div>@endif</section>
    <x-modal id="payCommission" icon="ph-hand-coins" title="Pay commission"><form method="POST" action="{{ route('ins.commission.pay') }}" class="space-y-4">@csrf<input type="hidden" name="intermediary_id" :value="row.id">
        <p class="text-sm"><strong x-text="row.name"></strong>: TZS <span x-text="Number(row.payable ?? 0).toLocaleString()"></span> can be paid now. <span x-show="row.tax > 0"><span x-text="row.tax"></span>% is held back as tax.</span></p>
        @include('insurer._money_fields', ['id' => 'com', 'date' => 'settled_on'])
        @include('insurer._buttons', ['modal' => 'payCommission', 'label' => 'Save payment'])
    </form></x-modal>
</div>
@endsection
