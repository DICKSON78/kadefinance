@extends('layouts.app')

@section('title', 'Women & Men - KADEFinance')

@section('content')
@php
    use App\Services\BranchPerformance;
    use App\Support\Money;

    [$women, $men, $other] = [$figures['Female'], $figures['Male'], $figures['']];
    $percent = fn ($value) => $value === null ? '—' : $value.'%';
    $number = fn ($value) => number_format($value);
    $amount = fn ($value) => $value === null ? '—' : Money::short($value);
    $share = fn (string $figure) => ($total = $women[$figure] + $men[$figure]) > 0 ? round($women[$figure] / $total * 100).'%' : '—';

    $sections = [
        'Taking part' => [
            ['Registered clients', 'registered', $number],
            ['Took part in the period', 'engaged', $number],
            ['Took part, of all registered', 'engagement_rate', $percent],
            ['New clients', 'new', $number],
            ['Members of a group', 'members', $number],
            ['Leaders of a group', 'leaders', $number],
        ],
        'Borrowing' => [
            ['Loan applications', 'applications', $number],
            ['Approved, of those decided', 'approval_rate', $percent],
            ['Loans paid out', 'loans', $number],
            ['Money lent', 'disbursed', $amount],
            ['Average loan', 'average_loan', $amount],
            ['Borrowers today', 'borrowers', $number],
            ['Loans outstanding today', 'portfolio', $amount],
        ],
        'Paying back and saving' => [
            ['Loan repayments', 'collected', $amount],
            ['Collected, of what fell due', 'collection_rate', $percent],
            ['Portfolio at risk today', 'par', $percent],
            ['Clients with savings today', 'savers', $number],
            ['Savings today', 'savings', $amount],
        ],
    ];
    $counted = ['registered', 'engaged', 'new', 'members', 'leaders', 'applications', 'loans', 'disbursed', 'borrowers', 'portfolio', 'collected', 'savers', 'savings'];
    $tabs = ['summary' => ['Summary', 'ph-squares-four'], 'compare' => ['Side by side', 'ph-scales'], 'who' => ['Age & branch', 'ph-users-three'], 'products' => ['Loan products', 'ph-tag']];
@endphp

<x-page-head title="Women & Men" subtitle="{{ $branch?->name ?? 'All branches' }}, {{ $period->label() }}">
    <x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions>
</x-page-head>

<x-period-filter :period="$period" route="reports.gender" :keep="['branch']">
    <div class="lg:w-52">
        <label class="form-label" for="branch">Branch</label>
        <x-form.select id="branch" name="branch">
            <option value="">All branches</option>
            @foreach($branches as $item)<option value="{{ $item->id }}" @selected($branch?->id === $item->id)>{{ $item->name }}</option>@endforeach
        </x-form.select>
    </div>
</x-period-filter>

<div x-data="{
        tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'summary',
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
    }">
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print" role="tablist" aria-label="Women and men">
        @foreach($tabs as $key => [$label, $icon])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm"
                    :class="tab === '{{ $key }}' && 'active'" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-summary" aria-labelledby="tab-summary" x-show="tab === 'summary'" class="space-y-4">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <x-stat-card icon="ph-gender-female" label="Women who took part" :value="$number($women['engaged'])" :hint2="$percent($women['engagement_rate']).' of '.$number($women['registered']).' registered'" />
            <x-stat-card icon="ph-gender-male" label="Men who took part" :value="$number($men['engaged'])" :hint2="$percent($men['engagement_rate']).' of '.$number($men['registered']).' registered'" />
            <x-stat-card icon="ph-hand-deposit" label="Money lent to women" :value="$share('disbursed')" :hint2="Money::short($women['disbursed']).' of '.Money::short($women['disbursed'] + $men['disbursed'])" />
            <x-stat-card icon="ph-piggy-bank" label="Savings held by women" :value="$share('savings')" :hint2="Money::short($women['savings']).' of '.Money::short($women['savings'] + $men['savings'])" />
        </div>

        <div class="grid lg:grid-cols-2 gap-4 items-start">
            <section class="card p-5">
                <h2 class="font-semibold">Clients who took part</h2>
                <p class="text-sm text-gray-500">Per month, last six months</p>
                <div class="flex flex-wrap gap-x-6 gap-y-1 mt-2 text-sm">
                    @foreach(['Women' => $women, 'Men' => $men] as $label => $row)
                        <span>{{ $label }} against the period before: <x-change :value="BranchPerformance::change($row['engaged'], $row['engaged_before'])" /></span>
                    @endforeach
                </div>
                <x-chart class="h-64 mt-4" title="Women and men who took part, per month" :money="false" :labels="$trend['labels']" :sets="[['label' => 'Women', 'values' => $trend['Female'], 'color' => '#8FC1E3'], ['label' => 'Men', 'values' => $trend['Male'], 'color' => '#F69872']]" />
            </section>
            <section class="card p-5">
                <h2 class="font-semibold">What they did</h2>
                <p class="text-sm text-gray-500">A client can appear under more than one activity.</p>
                <dl class="mt-4 space-y-4">
                    @foreach($activities as $label => $counts)
                        <div class="grid sm:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-2 sm:gap-4 sm:items-center">
                            <dt class="text-sm">{{ $label }}</dt>
                            <dd><x-gender-split :women="$counts['Female']" :men="$counts['Male']" /></dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </div>

        @if($other['registered'] > 0 || $groupLoans > 0)
            <p class="text-sm text-gray-600"><i class="ph ph-info"></i>
                @if($other['registered'] > 0){{ $number($other['registered']) }} {{ Str::plural('client', (int) $other['registered']) }} with no gender recorded, not counted above.@endif
                @if($groupLoans > 0){{ Money::short($groupLoans) }} was lent to whole groups and belongs to neither side.@endif
            </p>
        @endif
    </div>

    <div role="tabpanel" id="panel-compare" aria-labelledby="tab-compare" x-show="tab === 'compare'" x-cloak class="space-y-4">
        @foreach($sections as $title => $lines)
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $title }}</h2></div>
                <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                    <table class="kade-table table-fixed min-w-[34rem]">
                        <thead><tr><th class="w-2/5">Measure</th><th class="text-right">Women</th><th class="text-right">Men</th><th class="text-right">Women's share</th></tr></thead>
                        <tbody>
                            @foreach($lines as [$label, $figure, $format])
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-right tabular-nums font-semibold">{{ $format($women[$figure]) }}</td>
                                    <td class="text-right tabular-nums font-semibold">{{ $format($men[$figure]) }}</td>
                                    <td class="text-right tabular-nums text-gray-600">{{ in_array($figure, $counted, true) ? $share($figure) : '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-who" aria-labelledby="tab-who" x-show="tab === 'who'" x-cloak class="space-y-4">
        @foreach(array_filter(['Age' => $ages, 'Branch' => $byBranch->all()]) as $title => $rows)
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">By {{ Str::lower($title) }}</h2></div>
                <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                    <table class="kade-table">
                        <thead><tr><th>{{ $title }}</th><th>Registered</th><th>Took part in the period</th><th class="text-right">Women taking part</th><th class="text-right">Men taking part</th></tr></thead>
                        <tbody>
                            @foreach($rows as $label => $row)
                                <tr>
                                    <td class="font-medium">{{ $label }}</td>
                                    <td><x-gender-split :women="$row['registered']['Female']" :men="$row['registered']['Male']" /></td>
                                    <td><x-gender-split :women="$row['engaged']['Female']" :men="$row['engaged']['Male']" /></td>
                                    @foreach(['Female', 'Male'] as $gender)
                                        <td class="text-right tabular-nums">{{ $row['registered'][$gender] > 0 ? round($row['engaged'][$gender] / $row['registered'][$gender] * 100).'%' : '—' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-products" aria-labelledby="tab-products" x-show="tab === 'products'" x-cloak>
        <section class="card p-5">
            <h2 class="font-semibold">Money lent by product</h2>
            <p class="text-sm text-gray-500 mb-4">Loans paid out in the period</p>
            <dl class="space-y-4">
                @forelse($products as $label => $amounts)
                    <div class="grid sm:grid-cols-[14rem_minmax(0,1fr)] gap-2 sm:gap-4 sm:items-center">
                        <dt class="text-sm">{{ $label }}</dt>
                        <dd><x-gender-split money :women="$amounts['Female']" :men="$amounts['Male']" /></dd>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No loans paid out in this period.</p>
                @endforelse
            </dl>
        </section>
    </div>
</div>
@endsection
