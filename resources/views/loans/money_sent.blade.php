@extends('layouts.app')
@section('title', 'Where loans went - FedhaDesk')
@section('content')
@php
    use App\Models\MoneySending; use App\Support\Money; use App\Support\MoneyPlaces;
    $total = (float) $places->sum('total'); $received = (float) $places->sum('received'); $far = $places->whereIn('method', ['Bank', 'Mobile_Money']);
    $share = fn ($part) => $total > 0 ? round($part / $total * 100) : 0;
    $base = $period->query();
@endphp
@include('partials.module-tabs', ['module' => 'loans'])
<x-page-head title="Where loans went" subtitle="Which bank or network received them, {{ $period->label() }}"><x-slot:actions><a href="{{ route('loans.money_sent', request()->only(['method', 'provider', 'status']) + $base + ['export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a></x-slot:actions></x-page-head>
<x-period-filter :period="$period" route="loans.money_sent" :keep="['method', 'provider', 'status']">
    @foreach(['method', 'provider'] as $field)
        @if(request()->filled($field))
        <input type="hidden" name="{{ $field }}" value="{{ request($field) }}">
        @endif
    @endforeach
    <div class="lg:w-48"><label class="form-label" for="status">Status</label><x-form.select id="status" name="status"><option value="">All</option>@foreach(MoneySending::STATUSES as $value => [$label])<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</x-form.select></div>
</x-period-filter>
<x-stat-cards :cards="[
    ['ph-users-three', 'People who received', number_format($people), number_format($places->sum('loans')).' loans in these dates'],
    ['ph-paper-plane-tilt', 'Sent', Money::short($total), 'After fees and old loans'],
    ['ph-seal-check', 'Confirmed', Money::short($received), $share($received).'% of what was sent'],
    ['ph-hourglass-medium', 'Not confirmed', Money::short($total - $received), $places->sum('missing') > 0 ? Money::short($places->sum('missing')).' did not arrive' : 'Ask these borrowers'],
]" />
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    @foreach([['Bank', 'Banks', 'ph-bank'], ['Mobile_Money', 'Mobile money', 'ph-device-mobile']] as [$method, $title, $icon])
    @php $rows = $places->where('method', $method); @endphp
    <section class="card"><div class="card-header"><div><h2 class="font-semibold">{{ $title }}</h2><p class="text-sm text-gray-500">{{ Money::short($rows->sum('total')) }}, {{ $share($rows->sum('total')) }}% of all</p></div></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th data-mark="{{ $icon }}">{{ $method === 'Bank' ? 'Bank' : 'Network' }}</th><th class="text-right">People</th><th class="text-right">Sent (TZS)</th><th class="text-right">Confirmed</th></tr></thead><tbody>
            @forelse($rows as $row)<tr><td><a class="font-medium hover:underline" href="{{ route('loans.money_sent', $base + ['method' => $method, 'provider' => $row->provider ?? 'none']) }}#list">{{ MoneyPlaces::name($method, $row->provider) }}</a></td><td class="text-right tabular-nums">{{ number_format($row->people) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->total) }}</td><td class="text-right tabular-nums {{ $row->received < $row->total ? 'text-red-700' : 'text-green-700' }}">{{ $row->total > 0 ? round($row->received / $row->total * 100) : 0 }}%</td></tr>
            @empty<tr><td colspan="4"><x-empty :icon="$icon" title="Nothing was sent this way" /></td></tr>@endforelse
        </tbody></table></div></section>
    @endforeach
</div>
<div id="list"></div>
<x-data-card :rows="$sendings" title="Every payout" :count="$sendings->total()">
    @if(request()->hasAny(['method', 'provider']))<x-slot:actions><a href="{{ route('loans.money_sent', $base) }}" class="kade-chip active">{{ request('provider') && request('provider') !== 'none' ? MoneyPlaces::name(request('method'), request('provider')) : (MoneyPlaces::METHODS[request('method')] ?? 'Not written') }} <i class="ph ph-x"></i></a></x-slot:actions>
    @endif
    <table class="kade-table"><thead><tr><th>Client</th><th>Date</th><th>Went to</th><th>Reference</th><th>From</th><th class="text-right">Amount (TZS)</th><th>Status</th></tr></thead><tbody>
    @forelse($sendings as $row)<tr><td class="whitespace-nowrap"><x-person :of="$row->client" :sub="$row->loan?->loan_no" :href="route('loans.show', $row->loan_id)" /></td><td class="whitespace-nowrap">{{ $row->sent_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $row->sender?->name }}</span></td>
        <td>{{ $row->place() }}@if($row->account_no)<span class="block text-xs text-gray-600">{{ $row->account_no }}{{ $row->account_name ? ', '.$row->account_name : '' }}</span>@endif @if($row->note)<span class="block text-xs text-[#C8432B]">{{ $row->note }}</span>@endif</td><td>{{ $row->reference ?? '—' }}</td><td>{{ $row->coa?->name ?? '—' }}</td><td class="text-right tabular-nums font-semibold whitespace-nowrap">{{ number_format($row->amount) }}</td>
        <td>@include('loans._sending_status', ['sending' => $row])</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-paper-plane-tilt" title="No loan was paid out in these dates" /></td></tr>@endforelse
</tbody></table></x-data-card>
@if($sendings->hasPages())<div class="mt-4">{{ $sendings->links() }}</div>@endif
@include('loans._settle_modal')
@endsection
