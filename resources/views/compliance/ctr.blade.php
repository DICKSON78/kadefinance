@extends('layouts.app')
@section('title', 'Large cash and transfers - FedhaDesk')
@section('content')
@php use App\Models\ComplianceFiling; $is = fn (array $more): array => array_filter(['from' => $from, 'to' => $to, 'kind' => $kind, ...$more]); @endphp
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="Large cash and transfers" subtitle="The FIU has to be told of each one within 5 working days"><x-slot:actions>
    <a href="{{ route('compliance.ctr', $is(['view' => 'csv'])) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
    <button type="button" class="kade-btn kade-btn-primary" onclick="markSent()"><i class="ph ph-paper-plane-tilt"></i> Mark as sent</button>
</x-slot:actions></x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="To send" :value="number_format($waiting)" :hint2="$late ? $late.' past the time' : 'None is late'" />
    <x-stat-card icon="ph-check-circle" label="Sent" :value="number_format($sent)" :hint2="\App\Support\Money::share($sent, $sent + $waiting, 'of these days')" />
    <x-stat-card icon="ph-coins" label="Money in them" :value="\App\Support\Money::short($value)" hint2="Cash and transfers" />
    <x-stat-card icon="ph-gauge" label="Cash limit" :value="\App\Support\Money::short($limits['cash'])" :hint2="$limits['rate'] ? 'USD 10,000. Transfers USD 1,000' : 'Transfers '.\App\Support\Money::short($limits['transfer'])" />
</div>

@if(! $limits['rate'])<div class="notice notice-warning mb-4 flex flex-wrap items-center justify-between gap-3"><span><strong>The law counts in dollars, and no rate of the dollar is written.</strong> Until then the limits stay lower than the law, so more rows show than have to be sent.</span>@if($canFetchRate)<form method="POST" action="{{ route('compliance.ctr_rate') }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-currency-dollar"></i> Bring in the dollar rate</button></form>@endif</div>@endif

@if($signs->isNotEmpty())<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Worth a look <span class="badge badge-amber ml-1">{{ $signs->count() }}</span></h2></div>
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>What was seen</th><th class="text-right">Amount (TZS)</th><th>Until</th><th></th></tr></thead><tbody>
    @foreach($signs as $sign)<tr><td><x-person :of="$sign['client']" :href="route('clients.show', $sign['client'])" /></td><td>{{ $sign['what'] }}</td><td class="text-right font-semibold tabular-nums">{{ number_format($sign['amount']) }}</td><td class="whitespace-nowrap">{{ $sign['date']->format('d M Y') }}</td>
        <td class="text-right whitespace-nowrap"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="isFine(@js($sign['key']), @js($sign['client']->full_name))">It is fine</button> <a href="{{ route('compliance.str', ['sign' => $sign['key']]) }}" class="kade-btn kade-btn-primary kade-btn-xs">Report it</a></td></tr>@endforeach
    </tbody></table></div></section>@endif

<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
    <div class="flex gap-2">@foreach([ComplianceFiling::CASH => 'Cash', ComplianceFiling::TRANSFER => 'Transfers'] as $value => $label)<a href="{{ route('compliance.ctr', $is(['kind' => $value])) }}" class="kade-chip !px-4 !py-2 !text-sm {{ $kind === $value ? 'active' : '' }}">{{ $label }} ({{ $counts[$value] }})</a>@endforeach</div>
    <form method="GET" class="flex flex-wrap items-end gap-3"><input type="hidden" name="kind" value="{{ $kind }}">
        <div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ $from }}" /></div><div><label class="form-label" for="to">To</label><x-form.input type="date" id="to" name="to" value="{{ $to }}" /></div><button type="submit" class="kade-btn kade-btn-outline">Show</button></form>
</div>
<section class="card">
    <x-list-tools :rows="$rows" />
    <div class="overflow-x-auto"><table class="kade-table">
        <thead><tr><th class="w-10"><input type="checkbox" aria-label="Choose all" onchange="document.querySelectorAll('[form=sentForm][type=checkbox]').forEach(one => one.checked = this.checked)"></th><th>Date</th><th>Client</th><th>What</th><th class="text-right">Amount (TZS)</th><th>Send by</th></tr></thead>
        <tbody>@forelse($rows as $row)<tr>
            <td>@if(! $row['filing'])<input type="checkbox" form="sentForm" name="keys[]" value="{{ $row['key'] }}" aria-label="Choose this row">@endif</td>
            <td class="whitespace-nowrap">{{ $row['date']->format('d M Y') }}</td>
            <td><x-person :of="$row['client']" :href="$row['client'] ? route('clients.show', $row['client']) : null" empty="Not a client" /></td>
            <td>{{ $row['type'] }}<span class="block text-xs text-gray-600">{{ $row['method'] }}{{ $row['count'] > 1 ? ', '.$row['count'].' transactions' : '' }}</span></td>
            <td class="text-right font-semibold tabular-nums">{{ number_format($row['amount'], 2) }}</td>
            <td class="whitespace-nowrap">@if($row['filing'])<span class="badge badge-green">Sent</span><span class="block text-xs text-gray-600 mt-1">{{ $row['filing']->sent_on->format('d M Y') }}{{ $row['filing']->reference ? ', '.$row['filing']->reference : '' }}</span>@else<span class="badge badge-{{ $row['due']->lt(today()) ? 'red' : 'amber' }}">{{ $row['due']->format('d M Y') }}</span>@endif</td>
        </tr>@empty<tr><td colspan="6"><x-empty icon="ph-money-wavy" title="Nothing to send" subtitle="Nothing in these days reached the limit." /></td></tr>@endforelse</tbody>
    </table></div>
    @if($rows->hasPages())<div class="p-4">{{ $rows->links() }}</div>@endif
</section>

<x-modal id="sentModal" icon="ph-paper-plane-tilt" title="Mark as sent" subtitle="To the Financial Intelligence Unit"><form method="POST" action="{{ route('compliance.ctr_sent') }}" id="sentForm" class="space-y-4">@csrf
    <input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="to" value="{{ $to }}"><p class="text-sm font-medium" data-many></p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Sent on" name="sent_on" required><x-form.input type="date" id="sent_on" name="sent_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field><x-field label="Number the FIU gave" name="reference"><x-form.input id="reference" name="reference" maxlength="120" /></x-field></div>
    @include('insurer._buttons', ['modal' => 'sentModal', 'label' => 'Mark as sent'])</form></x-modal>
<x-modal id="fineModal" icon="ph-magnifying-glass" title="It is fine"><form method="POST" action="{{ route('compliance.ctr_fine') }}" class="space-y-4">@csrf<input type="hidden" name="key"><p class="text-sm font-medium" data-name></p>
    <x-field label="What you found out" name="why" required><x-form.input id="why" name="why" maxlength="120" placeholder="Sold a plot, the contract was seen" required /></x-field>
    @include('insurer._buttons', ['modal' => 'fineModal', 'label' => 'Save'])</form></x-modal>
@push('scripts')<script>
    function markSent() {
        const many = document.querySelectorAll('[form=sentForm][type=checkbox]:checked').length;
        if (! many) { window.showToast('Tick the rows that were sent first.', 'info'); return; }
        document.querySelector('#sentForm [data-many]').textContent = many === 1 ? '1 row' : many + ' rows';
        openModal('sentModal');
    }
    function isFine(key, name) { const form = document.querySelector('#fineModal form'); form.elements.key.value = key; form.querySelector('[data-name]').textContent = name; openModal('fineModal'); }
</script>@endpush
@endsection
