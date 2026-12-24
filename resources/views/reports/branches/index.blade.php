@extends('layouts.app')

@section('title', 'Branch Performance - KADEFinance')

@section('content')
@php
    use App\Services\BranchPerformance;
    use App\Support\Money;

    $sum = fn (string $figure, string $of = 'figures') => $rows->sum(fn ($row) => $row[$of][$figure]);
    $dates = ['from' => $performance->start->toDateString(), 'to' => $performance->end->toDateString()];
    $query = $dates + array_filter(request()->only(['region', 'institution']));
    $portfolio = $sum('portfolio');

    $leader = function (string $figure, callable $format, bool $lowest = false) use ($ranked) {
        $row = $ranked->filter(fn ($row) => $row['figures'][$figure] !== null)->sortBy("figures.{$figure}", SORT_REGULAR, ! $lowest)->first();

        return $row && ($lowest || $row['figures'][$figure] > 0) ? [$row, $format($row['figures'][$figure])] : null;
    };
    $percent = fn ($value) => $value === null ? '—' : $value.'%';
    $best = $ranked->first();
    $leaders = array_filter([
        'Highest income' => $leader('income', Money::short(...)),
        'Best net income' => $leader('net', Money::short(...)),
        'Most money lent' => $leader('disbursed', Money::short(...)),
        'Most collected' => $leader('collected', Money::short(...)),
        'Best collection rate' => $leader('collection_rate', $percent),
        'Lowest PAR' => $leader('par', $percent, true),
        'Fastest income growth' => $leader('income_growth', fn ($value) => '+'.$value.'%'),
        'Most new clients' => $leader('new_clients', fn ($value) => number_format($value)),
    ]);
    $tabs = ['summary' => ['Summary', 'ph-squares-four'], 'map' => ['Map', 'ph-map-trifold'], 'ranking' => ['Ranking', 'ph-ranking'], 'trends' => ['Trends', 'ph-chart-line-up'], 'lending' => ['Lending', 'ph-hand-coins']];
@endphp

<x-page-head title="Branch Performance" subtitle="{{ $performance->start->format('d M Y') }} to {{ $performance->end->format('d M Y') }}, compared with {{ $performance->previousStart->format('d M Y') }} to {{ $performance->previousEnd->format('d M Y') }}">
    <x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions>
</x-page-head>

@include('reports.branches._filters')

@if($rows->isEmpty())
    <div class="card"><x-empty icon="ph-buildings" title="No branches here" subtitle="Add a branch, or choose another region." /></div>
@else
<div x-data="{
        tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'summary',
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
    }">
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print" role="tablist" aria-label="Branch performance">
        @foreach($tabs as $key => [$label, $icon])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm"
                    :class="tab === '{{ $key }}' && 'active'" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-summary" aria-labelledby="tab-summary" x-show="tab === 'summary'" class="space-y-4">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <x-stat-card icon="ph-briefcase" label="Loans outstanding" :value="Money::short($portfolio)" hint2="Principal, today" />
            <x-stat-card icon="ph-hand-deposit" label="Money lent" :value="Money::short($sum('disbursed'))" :hint2="number_format($sum('loans')).' loans in the period'" />
            <x-stat-card icon="ph-hand-coins" label="Collected" :value="Money::short($sum('collected'))" hint2="Loan repayments" />
            <x-stat-card icon="ph-warning" label="Portfolio at risk" :value="$portfolio > 0 ? round($sum('at_risk') / $portfolio * 100, 1).'%' : '—'" :hint2="Money::short($sum('at_risk')).' on late loans'" />
            <x-stat-card icon="ph-trend-up" label="Income" :value="Money::short($sum('income'))" hint2="From the ledger" />
            <x-stat-card icon="ph-trend-down" label="Expenses" :value="Money::short($sum('expenses'))" hint2="From the ledger" />
            <x-stat-card icon="ph-scales" label="Net income" :value="Money::short($sum('net'))" hint2="Income less expenses" />
            <x-stat-card icon="ph-users-three" label="Borrowers" :value="number_format($sum('borrowers'))" :hint2="number_format($sum('new_clients')).' new clients'" />
        </div>

        @if($unassigned && array_filter($unassigned))
            <p class="text-sm text-gray-600"><i class="ph ph-info"></i>
                Not linked to any branch, so not counted above:
                {{ collect(['income' => 'income', 'expenses' => 'expenses', 'disbursed' => 'money lent', 'collected' => 'collected'])->filter(fn ($label, $key) => $unassigned[$key] != 0)->map(fn ($label, $key) => $label.' '.Money::short($unassigned[$key]))->when($unassigned['new_clients'] > 0, fn ($list) => $list->push(number_format($unassigned['new_clients']).' new clients'))->implode(', ') ?: 'installments due' }}.
            </p>
        @endif

        <section class="card p-5">
            <h2 class="font-semibold">Branch leaders</h2>
            <p class="text-sm text-gray-500">The score is the average of {{ Str::lower(collect(BranchPerformance::SCORE_PARTS)->join(', ', ' and ')) }}, each compared with the best branch (100).</p>
            @if($best)
                <div class="grid lg:grid-cols-[18rem_minmax(0,1fr)] gap-4 mt-4">
                    <a href="{{ route('reports.branches', $query + ['branch' => $best['id']]) }}" class="hero-card !p-5 flex flex-col justify-between gap-6 text-inherit no-underline">
                        <span class="flex items-center gap-3"><span class="hero-avatar !w-11 !h-11"><i class="ph-fill ph-trophy"></i></span><span class="text-sm">Best branch overall</span></span>
                        <span><b class="text-xl font-semibold block">{{ $best['name'] }}</b><span class="text-sm">Score {{ $best['score'] }} of 100</span></span>
                    </a>
                    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">
                        @foreach($leaders as $label => [$row, $value])
                            <div class="soft-row !items-start flex-col !gap-1">
                                <span class="text-xs text-gray-600">{{ $label }}</span>
                                <span class="text-lg font-semibold">{{ $value }}</span>
                                <span class="flex items-center gap-1.5 text-xs text-gray-600"><span class="w-2 h-2 rounded-full" style="background:{{ $colors[$row['id']] ?? '#9AA1B5' }}"></span>{{ $row['name'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <p class="text-sm text-gray-500 mt-4">No branch lent, collected or earned anything in this period.</p>
            @endif
        </section>
    </div>

    <div role="tabpanel" id="panel-map" aria-labelledby="tab-map" x-show="tab === 'map'" x-cloak class="grid grid-cols-1 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-4 items-start">
        @php $regionLink = fn (string $name) => route('reports.branches', array_merge($query, ['region' => $name])).'#ranking'; @endphp
        <section class="card p-5">
            <h2 class="font-semibold mb-3">Where the branches are</h2>
            <x-region-map :rows="$regionRows" :link="$regionLink" :measures="['portfolio' => 'Loans outstanding', 'disbursed' => 'Money lent', 'collected' => 'Collected', 'net' => 'Net income', 'par' => 'Portfolio at risk', 'borrowers' => 'Borrowers', 'branches' => 'Branches']" />
        </section>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">By region</h2></div>
            <div class="relative overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead><tr><th>Region</th><th class="text-right">Branches</th><th class="text-right">Outstanding</th><th>Share</th><th class="text-right">Collected</th><th class="text-right">PAR</th></tr></thead>
                    <tbody>
                        @foreach($regionRows as $row)
                            @php $share = $portfolio > 0 ? round($row['portfolio'] / $portfolio * 100) : 0; @endphp
                            <tr>
                                <td class="font-medium">@if($row['name'])<a href="{{ $regionLink($row['name']) }}" class="hover:underline">{{ $row['name'] }}</a>@else Not recorded @endif</td>
                                <td class="text-right tabular-nums">{{ $row['branches'] }}</td>
                                <td class="text-right tabular-nums font-semibold">{{ Money::short($row['portfolio']) }}</td>
                                <td><span class="text-xs text-gray-600">{{ $share }}%</span><div class="progress w-20 mt-1"><div class="progress-fill brand" style="width:{{ $share }}%"></div></div></td>
                                <td class="text-right tabular-nums">{{ Money::short($row['collected']) }}</td>
                                <td class="text-right tabular-nums">{{ $percent($row['par']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if(collect($regionRows)->contains('name', null))
                @can('branches.manage')
                    <p class="p-4 text-sm text-gray-600">Some branches have no region, so the map leaves them out. <a href="{{ route('admin.branches') }}" class="font-medium underline">Set their region</a></p>
                @endcan
            @endif
        </section>
    </div>

    <div role="tabpanel" id="panel-ranking" aria-labelledby="tab-ranking" x-show="tab === 'ranking'" x-cloak>
        <section class="card">
            <div class="card-header"><div><h2 class="font-semibold">Ranking</h2><p class="text-sm text-gray-500">Arrows compare with the period before. Outstanding, PAR, savings and staff are as of today.</p></div></div>
            <div class="relative overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead><tr>
                        <th>Rank</th><th>Branch</th>
                        @if($institutions->isNotEmpty())<th>Institution</th>@endif
                        <th>Score</th><th class="text-right">Income</th><th class="text-right">Expenses</th><th class="text-right">Net income</th><th class="text-right">Money lent</th><th class="text-right">Collected</th><th class="text-right">Collection rate</th><th class="text-right">Outstanding</th><th class="text-right">PAR</th><th class="text-right">Borrowers</th><th class="text-right">New clients</th><th class="text-right">Savings</th><th class="text-right">Staff</th><th class="text-right">Outstanding per staff</th>
                    </tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php $f = $row['figures']; @endphp
                            <tr>
                                <td class="font-semibold">@if($row['rank'])@if($row['rank'] === 1)<i class="ph-fill ph-trophy text-[#C98412]"></i> @endif#{{ $row['rank'] }}@else<span class="text-xs font-normal text-gray-500">{{ $row['active'] ? 'No activity' : 'Inactive' }}</span>@endif</td>
                                <td><a href="{{ route('reports.branches', $query + ['branch' => $row['id']]) }}" class="font-semibold hover:underline inline-flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full" style="background:{{ $colors[$row['id']] ?? '#9AA1B5' }}"></span>{{ $row['name'] }}</a><p class="text-xs text-gray-500">{{ $row['region'] ?? 'Region not recorded' }}</p></td>
                                @if($institutions->isNotEmpty())<td>{{ $row['institution'] }}</td>@endif
                                <td>
                                    @if($row['score'] === null)—@else
                                        <div class="w-24" title="{{ collect($row['score_parts'])->map(fn ($points, $part) => BranchPerformance::SCORE_PARTS[$part].': '.$points)->implode("\n") }}"><b class="font-semibold">{{ $row['score'] }}</b> <span class="text-xs text-gray-500">of 100</span><div class="progress mt-1"><div class="progress-fill brand" style="width:{{ $row['score'] }}%"></div></div></div>
                                    @endif
                                </td>
                                @foreach(['income' => false, 'expenses' => true, 'net' => false, 'disbursed' => false, 'collected' => false] as $figure => $inverse)
                                    <td class="text-right tabular-nums"><span class="{{ $f[$figure] < 0 ? 'text-red-600' : '' }}">{{ number_format($f[$figure]) }}</span><br><x-change :value="$row['change'][$figure]" :inverse="$inverse" /></td>
                                @endforeach
                                <td class="text-right tabular-nums">{{ $percent($f['collection_rate']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($f['portfolio']) }}</td>
                                <td class="text-right"><span class="badge badge-{{ $f['par'] === null ? 'gray' : ($f['par'] > 10 ? 'red' : ($f['par'] > 5 ? 'amber' : 'green')) }}">{{ $percent($f['par']) }}</span></td>
                                <td class="text-right tabular-nums">{{ number_format($f['borrowers']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($f['new_clients']) }}<br><x-change :value="$row['change']['new_clients']" /></td>
                                <td class="text-right tabular-nums">{{ number_format($f['savings']) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($f['staff']) }}</td>
                                <td class="text-right tabular-nums">{{ $f['staff'] > 0 ? number_format($f['portfolio'] / $f['staff']) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @php $limited = $shown->count() < $rows->count() ? "The {$shown->count()} branches with the highest score. Choose a region to see others." : null; @endphp
    <div role="tabpanel" id="panel-trends" aria-labelledby="tab-trends" x-show="tab === 'trends'" x-cloak class="space-y-4">
        @if($limited)<p class="text-sm text-gray-600">{{ $limited }}</p>@endif
        <section class="card p-5">
            <h2 class="font-semibold">Money collected</h2>
            <p class="text-sm text-gray-500">{{ $trend['monthly'] ? 'Per month' : 'Per day' }}, by branch</p>
            @php $lines = $shown->filter(fn ($row) => array_filter($trend['collected'][$row['id']] ?? [])); @endphp
            @if($lines->isEmpty())
                <p class="text-sm text-gray-500 py-10 text-center">No repayments in this period.</p>
            @else
                <x-chart class="h-72 mt-4" title="Money collected by branch" type="line" :labels="$trend['labels']" :sets="$lines->map(fn ($row) => ['label' => $row['name'], 'values' => $trend['collected'][$row['id']], 'color' => $colors[$row['id']]])" />
            @endif
        </section>
        <div class="grid md:grid-cols-2 gap-4">
            @foreach(['disbursed' => ['Money lent', 'money'], 'net' => ['Net income', 'money'], 'portfolio' => ['Loans outstanding today', 'money'], 'par' => ['Portfolio at risk today', 'percent']] as $figure => [$title, $unit])
                <section class="card p-5">
                    <h2 class="font-semibold">{{ $title }}</h2>
                    <x-chart class="h-56 mt-4" :title="$title.' by branch'" :unit="$unit" :labels="$shown->pluck('name')" :sets="[['values' => $shown->map(fn ($row) => round($row['figures'][$figure] ?? 0, 1)), 'color' => $shown->map(fn ($row) => $colors[$row['id']])->values()]]" />
                </section>
            @endforeach
        </div>
    </div>

    <div role="tabpanel" id="panel-lending" aria-labelledby="tab-lending" x-show="tab === 'lending'" x-cloak>
        @if($limited)<p class="text-sm text-gray-600 mb-4">{{ $limited }}</p>@endif
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($shown as $row)
                <section class="card p-5">
                    <h2 class="font-semibold flex items-center gap-2"><span class="w-2.5 h-2.5 rounded-full" style="background:{{ $colors[$row['id']] }}"></span>{{ $row['name'] }}@if($row['rank'])<span class="badge badge-gray">#{{ $row['rank'] }}</span>@endif</h2>
                    <p class="text-sm text-gray-500 mb-4">{{ Money::short($row['figures']['disbursed']) }} lent in {{ number_format($row['figures']['loans']) }} {{ Str::plural('loan', (int) $row['figures']['loans']) }}</p>
                    <h3 class="text-sm font-medium mb-2">By product</h3>
                    <x-share-bars :rows="($products[$row['id']] ?? collect())->pluck('value', 'label')" :color="$colors[$row['id']]" empty="No loans paid out in this period." />
                    @if($officers->has($row['id']))
                        <h3 class="text-sm font-medium mt-5 mb-2">By loan officer</h3>
                        <ul class="text-sm divide-y divide-[#E9EBF4]">
                            @foreach($officers[$row['id']]->take(5) as $officer)
                                <li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $officer->label }}</span><span class="text-gray-600 whitespace-nowrap">{{ $officer->count }} {{ Str::plural('loan', $officer->count) }}, {{ Money::short($officer->value) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</div>
@endif
@endsection
