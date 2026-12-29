@extends('layouts.app')

@section('title', $row['name'].' - Branch Performance')

@section('content')
@php
    use App\Services\BranchPerformance;
    use App\Support\Money;

    $f = $row['figures'];
    $color = $colors[$row['id']] ?? '#6E72A8';
    $back = route('reports.branches', ['from' => $performance->start->toDateString(), 'to' => $performance->end->toDateString()] + array_filter(request()->only(['region', 'institution'])));
    $percent = fn ($value) => $value === null ? '—' : $value.'%';
    $versus = fn (string $figure) => ($change = $row['change'][$figure]) === null ? 'No earlier data' : ($change == 0 ? 'Same as the period before' : ($change > 0 ? '+' : '').$change.'% on the period before');
    $padded = fn (array $values) => array_pad(array_slice($values, 0, count($trend['labels'])), count($trend['labels']), 0);
@endphp

<x-page-head title="Branch Performance" subtitle="{{ $performance->start->format('d M Y') }} to {{ $performance->end->format('d M Y') }}, compared with {{ $performance->previousStart->format('d M Y') }} to {{ $performance->previousEnd->format('d M Y') }}">
    <x-slot:actions>
        <a href="{{ $back }}" class="kade-btn kade-btn-outline no-print"><i class="ph ph-arrow-left"></i> All branches</a>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
    </x-slot:actions>
</x-page-head>

@include('reports.branches._filters')

<div class="space-y-4">
    <div class="hero-card flex flex-wrap items-center gap-5">
        <div class="hero-avatar"><i class="ph ph-buildings"></i></div>
        <div class="flex-1 min-w-0">
            <h2 class="hero-title">{{ $row['name'] }}</h2>
            <div class="hero-meta">
                <span><i class="ph ph-map-pin"></i> {{ $row['region'] ?? 'Region not recorded' }}</span>
                <span><i class="ph ph-identification-badge"></i> {{ number_format($f['staff']) }} staff</span>
                @if($f['waiting'] > 0)<span><i class="ph ph-tray"></i> {{ number_format($f['waiting']) }} applications waiting</span>@endif
            </div>
        </div>
        <div class="text-right">
            @if($row['rank'])
                <p class="text-2xl font-semibold">#{{ $row['rank'] }} <span class="text-sm font-normal">of {{ $ranked->count() }}</span></p>
                <p class="text-sm">Score {{ $row['score'] }} of 100</p>
            @else
                <p class="text-sm">Not ranked: {{ $row['active'] ? 'no activity' : 'inactive' }}</p>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card icon="ph-trend-up" label="Income" :value="Money::short($f['income'])" :hint2="$versus('income')" />
        <x-stat-card icon="ph-trend-down" label="Expenses" :value="Money::short($f['expenses'])" :hint2="$versus('expenses')" />
        <x-stat-card icon="ph-scales" label="Net income" :value="Money::short($f['net'])" :hint2="$versus('net')" />
        <x-stat-card icon="ph-hand-deposit" label="Money lent" :value="Money::short($f['disbursed'])" :hint2="$versus('disbursed')" />
        <x-stat-card icon="ph-money-wavy" label="Collected" :value="Money::short($f['collected'])" :hint2="$versus('collected')" />
        <x-stat-card icon="ph-check-circle" label="Collection rate" :value="$percent($f['collection_rate'])" hint2="Paid of what fell due" />
        <x-stat-card icon="ph-briefcase" label="Outstanding" :value="Money::short($f['portfolio'])" hint2="Principal, today" />
        <x-stat-card icon="ph-warning" label="Portfolio at risk" :value="$percent($f['par'])" :hint2="Money::short($f['at_risk']).' on late loans'" />
        <x-stat-card icon="ph-user-plus" label="New clients" :value="number_format($f['new_clients'])" :hint2="$versus('new_clients')" />
        <x-stat-card icon="ph-piggy-bank" label="Savings" :value="Money::short($f['savings'])" hint2="Balances today" />
        <x-stat-card icon="ph-users-three" label="Borrowers" :value="number_format($f['borrowers'])" hint2="With an open loan today" />
        <x-stat-card icon="ph-identification-badge" label="Outstanding per staff" :value="$f['staff'] > 0 ? Money::short($f['portfolio'] / $f['staff']) : '—'" :hint2="number_format($f['staff']).' active staff'" />
    </div>

    <section class="card p-5">
        <h2 class="font-semibold">What the score is made of</h2>
        @if($row['rank'])
            <p class="text-sm text-gray-500">Each part compares this branch with the best branch of the period (100).</p>
            <div class="grid sm:grid-cols-2 xl:grid-cols-5 gap-5 mt-4">
                @foreach(BranchPerformance::SCORE_PARTS as $part => $label)
                    @php $points = $row['score_parts'][$part] ?? null; @endphp
                    <div>
                        <div class="flex justify-between text-sm"><span>{{ $label }}</span><b class="font-semibold">{{ $points ?? '—' }}</b></div>
                        <div class="progress mt-1.5"><div class="progress-fill brand" style="width:{{ $points ?? 0 }}%"></div></div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-sm text-gray-500">This branch is not scored, because it had no activity in the period or is inactive.</p>
        @endif
    </section>

    <div class="grid lg:grid-cols-2 gap-4">
        @foreach(['collected' => 'Money collected', 'disbursed' => 'Money lent'] as $figure => $title)
            <section class="card p-5">
                <h2 class="font-semibold">{{ $title }}</h2>
                <p class="text-sm text-gray-500">{{ $trend['monthly'] ? 'Per month' : 'Per day' }}; the dashed line is the period before</p>
                <x-chart class="h-64 mt-4" :title="$title" type="line" :labels="$trend['labels']" :sets="[
                    ['label' => 'This period', 'values' => $padded($trend[$figure][$row['id']] ?? []), 'color' => $color],
                    ['label' => 'Period before', 'values' => $padded($previousTrend[$figure][$row['id']] ?? []), 'color' => '#9AA1B5', 'dashed' => true],
                ]" />
            </section>
        @endforeach
    </div>

    <div class="grid md:grid-cols-2 xl:grid-cols-4 gap-4">
        <section class="card p-5"><h2 class="font-semibold mb-4">Collections by payment method</h2><x-share-bars :rows="$methods" color="#8FC1E3" empty="No repayments in this period." /></section>
        <section class="card p-5"><h2 class="font-semibold mb-4">Income by account</h2><x-share-bars :rows="$income" color="#6E72A8" empty="No income posted in this period." /></section>
        <section class="card p-5"><h2 class="font-semibold mb-4">Expenses by account</h2><x-share-bars :rows="$expenses" color="#F69872" empty="No expenses posted in this period." /></section>
        <section class="card p-5"><h2 class="font-semibold mb-4">Money lent by product</h2><x-share-bars :rows="($products[$row['id']] ?? collect())->pluck('value', 'label')" color="#FCC077" empty="No loans paid out in this period." /></section>
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Loan officers</h2></div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead><tr><th>Officer</th><th class="text-right">Loans paid out</th><th class="text-right">Money lent</th></tr></thead>
                <tbody>
                    @forelse($officers[$row['id']] ?? [] as $officer)
                        <tr><td class="font-medium">{{ $officer->label }}</td><td class="text-right tabular-nums">{{ number_format($officer->count) }}</td><td class="text-right tabular-nums">{{ number_format($officer->value) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-gray-500 py-8">No loans paid out in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@if($branch)<div class="mt-4 no-print"><x-extra-forms kind="branch" :record="$branch" /></div>@endif
@endsection
