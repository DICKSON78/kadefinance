@extends('layouts.app')

@section('title', 'Area Analysis - FedhaDesk')

@section('content')
@php
    use App\Support\Locations;
    use App\Support\Money;

    ['label' => $label, 'plural' => $plural] = Locations::LEVELS[$level];
    $number = fn ($value) => number_format($value);
    $places = $rows->whereNotNull('id');
    $missing = (int) ($rows->firstWhere('id', null)['clients'] ?? 0);
    $next = array_keys(Locations::LEVELS)[count($inside) + 1] ?? null;
    $base = $period->query() + array_filter(['branch' => $branch?->id]);
    $opened = collect($inside)->map(fn ($place) => $place->id)->all();
    $top = $places->take(8);
@endphp

<x-page-head title="Area Analysis" subtitle="{{ $branch?->name ?? 'All branches' }}, {{ $period->label() }}">
    <x-slot:actions>
        <a href="{{ route('reports.areas', $base + $opened + ['export' => 'csv']) }}" class="kade-btn kade-btn-outline no-print"><i class="ph ph-file-csv"></i> CSV</a>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<x-period-filter :period="$period" route="reports.areas" :keep="['branch', 'region', 'district', 'ward']">
    @foreach($opened as $name => $id)<input type="hidden" name="{{ $name }}" value="{{ $id }}">@endforeach
    <div class="lg:w-52">
        <label class="form-label" for="branch">Branch</label>
        <x-form.select id="branch" name="branch">
            <option value="">All branches</option>
            @foreach($branches as $item)<option value="{{ $item->id }}" @selected($branch?->id === $item->id)>{{ $item->name }}</option>@endforeach
        </x-form.select>
    </div>
</x-period-filter>

<nav class="flex flex-wrap items-center gap-2 mb-4 text-sm" aria-label="Place">
    <a href="{{ route('reports.areas', $base) }}" class="kade-chip {{ $inside ? '' : 'active' }}"><i class="ph ph-globe-hemisphere-east"></i> Tanzania</a>
    @foreach($inside as $name => $place)
        <i class="ph ph-caret-right text-gray-400" aria-hidden="true"></i>
        <a href="{{ route('reports.areas', $base + array_slice($opened, 0, $loop->iteration, true)) }}" class="kade-chip {{ $loop->last ? 'active' : '' }}" @if($loop->last) aria-current="page" @endif>{{ $place->name }}</a>
    @endforeach
</nav>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Clients" :value="$number($total['clients'])" :hint2="'in '.$number($places->count()).' '.($places->count() === 1 ? 'place' : 'places').', '.$number($total['new']).' new'" />
    <x-stat-card icon="ph-hand-deposit" label="Money lent" :value="Money::short($total['disbursed'])" :hint2="$number($total['loans']).' '.Str::plural('loan', (int) $total['loans']).' in the period'" />
    <x-stat-card icon="ph-wallet" label="Loans outstanding" :value="Money::short($total['portfolio'])" :hint2="$number($total['borrowers']).' '.Str::plural('borrower', (int) $total['borrowers']).' today'" />
    <x-stat-card icon="ph-warning-circle" label="Portfolio at risk" :value="$total['par'] === null ? '—' : $total['par'].'%'" :hint2="Money::short($total['at_risk']).' on late loans'" />
</div>

@if($missing > 0)
    <p class="text-sm text-gray-600 mb-4"><i class="ph ph-info"></i> {{ $number($missing) }} {{ Str::plural('client', $missing) }} here {{ $missing === 1 ? 'has' : 'have' }} no {{ $level }} recorded. Add it on the client's page and it will be counted in its place.</p>
@endif

@if($top->count() > 1)
    <div class="grid lg:grid-cols-2 gap-4 mb-4">
        <section class="card p-5">
            <h2 class="font-semibold">Clients</h2>
            <p class="text-sm text-gray-500">{{ $places->count() > 8 ? 'The eight places with most clients' : $plural }}</p>
            <x-chart type="bar" class="h-64 mt-4" title="Clients per place" :money="false" :labels="$top->pluck('name')->all()" :sets="[['label' => 'Women', 'values' => $top->pluck('women')->all(), 'color' => '#8FC1E3'], ['label' => 'Men', 'values' => $top->pluck('men')->all(), 'color' => '#F69872']]" />
        </section>
        <section class="card p-5">
            <h2 class="font-semibold">Lending</h2>
            <p class="text-sm text-gray-500">Loans outstanding today, and the part on late loans</p>
            <x-chart type="bar" class="h-64 mt-4" title="Loans outstanding per place" :labels="$top->pluck('name')->all()" :sets="[['label' => 'Outstanding', 'values' => $top->pluck('portfolio')->all(), 'color' => '#8FC1E3'], ['label' => 'On late loans', 'values' => $top->pluck('at_risk')->all(), 'color' => '#F69872']]" />
        </section>
    </div>
@endif

<section class="card">
    <div class="card-header"><h2 class="font-semibold">{{ $plural }}</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr>
                <th>{{ $label }}</th>
                @if($institutions !== null)<th class="text-right">Institutions</th>@endif
                <th class="text-right">Clients</th><th>Women and men</th><th class="text-right">New</th><th class="text-right">Lent</th><th class="text-right">Collected</th><th class="text-right">Outstanding</th><th class="text-right">PAR</th><th class="text-right">Savings</th>
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="font-medium">
                            @if($next && $row['id'])
                                <a href="{{ route('reports.areas', $base + $opened + [$level => $row['id']]) }}" class="inline-flex items-center gap-1.5 text-[#4E5186] hover:underline">{{ $row['name'] }} <i class="ph ph-caret-right text-xs" aria-hidden="true"></i></a>
                            @else
                                <span class="{{ $row['id'] ? '' : 'text-gray-500' }}">{{ $row['name'] }}</span>
                            @endif
                        </td>
                        @if($institutions !== null)<td class="text-right tabular-nums">{{ $number($institutions[$row['id'] ?? 0] ?? 0) }}</td>@endif
                        <td class="text-right tabular-nums font-semibold">{{ $number($row['clients']) }}</td>
                        <td><x-gender-split :women="$row['women']" :men="$row['men']" /></td>
                        <td class="text-right tabular-nums">{{ $number($row['new']) }}</td>
                        <td class="text-right tabular-nums">{{ Money::short($row['disbursed']) }}</td>
                        <td class="text-right tabular-nums">{{ Money::short($row['collected']) }}</td>
                        <td class="text-right tabular-nums font-semibold">{{ Money::short($row['portfolio']) }}</td>
                        <td class="text-right tabular-nums">{{ $row['par'] === null ? '—' : $row['par'].'%' }}</td>
                        <td class="text-right tabular-nums">{{ Money::short($row['savings']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $institutions === null ? 9 : 10 }}" class="text-center text-gray-500 py-10">No clients here yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<p class="text-sm text-gray-500 mt-3">Counted by the client's home address. Loans to a whole group are not shown here, because their members can live in different places.</p>
@endsection
