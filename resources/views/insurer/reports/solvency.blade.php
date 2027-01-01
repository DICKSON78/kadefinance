@extends('layouts.app')

@section('title', 'Solvency - FedhaDesk')

@section('content')
@php use App\Services\Insurance\Solvency; use App\Support\Money; $money = fn (float $amount): string => $amount < 0 ? '('.number_format(-$amount).')' : number_format($amount); @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Solvency" subtitle="Whether the company can pay everything it owes">
    <x-slot:actions>@can('ins.setup')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('assets')"><i class="ph ph-sliders-horizontal"></i> Assets that count</button>@endcan <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('quarter')"><i class="ph ph-file-pdf"></i> Quarter summary</button></x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-scales" label="Assets above liabilities" :value="Money::short($now['over'])" hint2="As of today" />
    <x-stat-card icon="ph-flag" label="Needed" :value="Money::short($now['needed'])" :hint2="Solvency::SHARE.'% of '.Money::short($now['net']).' net premium'" />
    <x-stat-card icon="{{ $now['passes'] ? 'ph-check-circle' : 'ph-warning' }}" :label="$now['passes'] ? 'To spare' : 'Short by'" :value="Money::short(abs($now['spare']))" :hint2="$now['passes'] ? 'Above what is needed' : 'Below what is needed'" />
    <x-stat-card icon="ph-percent" label="Of what is needed" :value="$now['cover'] === null ? '—' : number_format(max(0, $now['cover'])).'%'" :hint2="$now['cover'] === null ? 'No premium in 12 months' : '100% or more is right'" />
</div>
@unless($now['passes'])<div class="notice notice-danger mb-4"><span><strong>The company is TZS {{ number_format(abs($now['spare'])) }} short today.</strong> More capital, less risk kept, or assets that count have to bring it back.</span></div>@endunless
<div class="grid lg:grid-cols-2 gap-4 items-start mb-4">
    @foreach(['assets' => ['What it owns', 'unposted_assets', 'owned', 'Assets that count'], 'liabilities' => ['What it owes', 'unposted_liabilities', 'owed', 'Liabilities']] as $side => [$title, $extra, $total, $label])
        <section class="card"><div class="card-header"><h2 class="font-semibold">{{ $title }}</h2></div><div class="overflow-x-auto"><table data-plain class="kade-table">
            <thead><tr><th>Account</th><th class="text-right">TZS</th></tr></thead>
            <tbody>@forelse($now[$side] as $row)<tr class="{{ ($row['counts'] ?? true) ? '' : 'text-gray-500' }}"><td>{{ $row['name'] }}@unless($row['counts'] ?? true)<span class="badge badge-gray ml-1">Not counted</span>@endunless</td><td class="text-right tabular-nums">{{ $money($row['amount']) }}</td></tr>@empty<tr><td colspan="2" class="text-sm text-gray-600">Nothing in the accounts.</td></tr>@endforelse
                @if(abs($now[$extra]) >= 0.01)<tr><td>Reserves since the last month that was closed</td><td class="text-right tabular-nums">{{ $money($now[$extra]) }}</td></tr>@endif
                <tr class="font-semibold"><td>{{ $label }}</td><td class="text-right tabular-nums">{{ $money($now[$total]) }}</td></tr></tbody>
        </table></div></section>
    @endforeach
</div>
<section class="card"><div class="card-header"><h2 class="font-semibold">The last four quarters</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table data-plain class="kade-table">
    <thead><tr><th>At the end of</th><th class="text-right">Assets</th><th class="text-right">Liabilities</th><th class="text-right">Difference</th><th class="text-right">Net premium, 12 months</th><th class="text-right">Needed</th><th>Result</th></tr></thead>
    <tbody>@foreach($quarters as $row)<tr><td class="font-medium">{{ $row['day']->format('d M Y') }}</td>@foreach(['owned', 'owed', 'over', 'net', 'needed'] as $key)<td class="text-right tabular-nums">{{ $money($row[$key]) }}</td>@endforeach<td><span class="badge badge-{{ $row['passes'] ? 'green' : 'red' }}">{{ $row['passes'] ? 'Enough' : 'Short' }}</span></td></tr>@endforeach</tbody>
</table></div></section>
<x-modal id="quarter" icon="ph-file-pdf" title="Quarter summary" subtitle="The figures for the return of one quarter"><form method="GET" action="{{ route('ins.solvency.quarter') }}" target="_blank" data-manual class="space-y-4">
    <x-field label="Quarter" name="end" required><x-form.select id="end" name="end" required>@foreach($choices as $end)<option value="{{ $end->toDateString() }}">{{ $end->startOfQuarter()->format('M') }} to {{ $end->format('M Y') }}</option>@endforeach</x-form.select></x-field>
    <p class="text-sm text-gray-600">This is your own summary, not the form of the authority.</p>
    <div class="flex justify-end gap-3"><button type="submit" name="as" value="csv" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</button><button type="submit" name="as" value="pdf" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> PDF</button></div>
</form></x-modal>
@can('ins.setup')<x-modal id="assets" icon="ph-sliders-horizontal" title="Assets that do not count" subtitle="Tick what the authority does not accept"><form method="POST" action="{{ route('ins.solvency.assets') }}" class="space-y-4">@csrf @method('PUT')
    <div class="space-y-2 max-h-80 overflow-y-auto">@foreach($now['assets'] as $row)<label class="flex items-center justify-between gap-3 text-sm rounded-lg bg-gray-50 px-3 py-2"><span class="flex items-center gap-2"><input type="checkbox" name="accounts[]" value="{{ $row['code'] }}" @checked(! $row['counts']) class="rounded border-gray-300"> {{ $row['name'] }}</span><span class="tabular-nums text-gray-600">{{ $money($row['amount']) }}</span></label>@endforeach</div>
    @include('insurer._buttons', ['modal' => 'assets', 'label' => 'Save'])</form></x-modal>@endcan
@endsection
