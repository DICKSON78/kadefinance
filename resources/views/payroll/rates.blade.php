@extends('layouts.app')

@section('title', 'Tax & Rates - FedhaDesk')

@section('content')
@php
    $day = fn ($from) => \Carbon\Carbon::parse($from)->format('F Y');
    $from = $now->first()?->starts_on;
    $rate = fn (string $category) => ($one = $payheads->firstWhere('category', $category)) ? $one->percentIn($month).'%' : 'Not set';
    $steps = old('from') ? collect(old('from'))->map(fn ($at, $key) => ['from' => $at, 'rate' => old('rate')[$key] ?? ''])->values() : $now->map(fn ($band) => ['from' => (float) $band->band_from, 'rate' => (float) $band->rate_pct])->values();
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])
<x-page-head title="Tax & Rates" subtitle="What the law takes from a salary, from which month">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('newRate')"><i class="ph ph-percent"></i> New percentage</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newBands')"><i class="ph ph-plus"></i> New tax steps</button></x-slot:actions>
</x-page-head>
<x-stat-cards :cards="[
    ['ph-receipt', 'Tax (PAYE)', $now->count().' steps', $now->isEmpty() ? 'None set' : 'Up to '.(float) $now->max('rate_pct').'%'],
    ['ph-piggy-bank', 'Pension', $rate('stat-nssf-emp'), 'Employer adds '.$rate('stat-emp-nssf')],
    ['ph-graduation-cap', 'Skills levy (SDL)', $rate('stat-emp-sdl'), 'Paid by the employer'],
    ['ph-first-aid-kit', 'Workers compensation (WCF)', $rate('stat-emp-wcf'), 'Paid by the employer'],
]" />

<div class="grid lg:grid-cols-2 gap-4 items-start">
    <section class="card min-w-0">
        <div class="card-header"><div><h2 class="font-semibold">Tax steps in force</h2><p class="text-sm text-gray-600">{{ $from ? 'From '.$day($from) : 'Since the start' }}, for one month</p></div></div>
        <div class="overflow-x-auto"><table class="kade-table" data-plain>
            <thead><tr><th class="text-right">Above (TZS)</th><th class="text-right">Up to (TZS)</th><th class="text-right">Tax on this part</th></tr></thead>
            <tbody>@forelse($now as $band)<tr><td class="text-right tabular-nums">{{ number_format($band->band_from) }}</td><td class="text-right tabular-nums">{{ $band->band_to ? number_format($band->band_to) : 'No end' }}</td><td class="text-right tabular-nums font-semibold">{{ (float) $band->rate_pct }}%</td></tr>
            @empty<tr><td colspan="3"><x-empty icon="ph-receipt" title="No tax steps" subtitle="No tax is taken from any salary until they are written." /></td></tr>@endforelse</tbody>
        </table></div>
    </section>
    <section class="card min-w-0">
        <div class="card-header"><div><h2 class="font-semibold">History</h2><p class="text-sm text-gray-600">Each month uses what was in force then</p></div></div>
        <div class="overflow-x-auto"><table class="kade-table" data-plain>
            <thead><tr><th>What</th><th>From</th><th data-mark="none"></th></tr></thead>
            <tbody>
                @foreach($sets as $start => $bands)<tr><td><span class="font-medium">Tax steps</span><small class="block text-gray-600">{{ $bands->map(fn ($band) => (float) $band->rate_pct.'%')->implode(', ') }}</small></td><td>{{ $start === '' ? 'The start' : $day($start) }}@if($start !== '' && substr($start, 0, 7) > $month) <span class="badge badge-amber">Coming</span>@endif</td><td class="text-right">@if($start !== '')@include('payroll._rate_remove', ['kind' => 'bands', 'key' => $start, 'what' => 'the tax steps from '.$day($start)])@endif</td></tr>@endforeach
                @foreach($payheads as $payhead)
                @foreach($payhead->rates->sortByDesc('starts_on') as $one)<tr><td><span class="font-medium">{{ $payhead->plainName() }}</span><small class="block text-gray-600">{{ $one->percentage_value }}%</small></td><td>{{ $day($one->starts_on) }}@if($one->starts_on->format('Y-m') > $month) <span class="badge badge-amber">Coming</span>@endif</td><td class="text-right">@include('payroll._rate_remove', ['kind' => 'rate', 'key' => $one->id, 'what' => $payhead->plainName().' from '.$day($one->starts_on)])</td></tr>@endforeach
                <tr><td><span class="font-medium">{{ $payhead->plainName() }}</span><small class="block text-gray-600">{{ (float) $payhead->percentage_value }}%</small></td><td>The start</td><td></td></tr>
                @endforeach
            </tbody>
        </table></div>
    </section>
</div>

<x-modal id="newBands" icon="ph-receipt" title="New tax steps" subtitle="Earlier months keep the steps they have">
    <form method="POST" action="{{ route('payroll.rates.bands') }}" class="space-y-4" x-data="{ steps: @js($steps->isEmpty() ? [['from' => 0, 'rate' => 0]] : $steps) }">
        @csrf
        <x-field label="First month" name="bands_starts" required :error="$errors->first('from')"><x-form.input type="month" id="bands_starts" name="starts" value="{{ old('from') ? old('starts') : today()->addMonth()->format('Y-m') }}" required /></x-field>
        <div class="space-y-2"><div class="grid grid-cols-[1fr_7rem_2.25rem] gap-2 text-sm font-medium text-gray-700"><span>Salary above (TZS)</span><span>Tax (%)</span><span></span></div>
            <template x-for="(step, at) in steps" :key="at"><div class="grid grid-cols-[1fr_7rem_2.25rem] gap-2 items-center">
                <x-form.input type="number" name="from[]" min="0" step="0.01" x-model="step.from" ::readonly="at === 0" ::aria-label="'Step ' + (at + 1) + ' begins above'" required />
                <x-form.input type="number" name="rate[]" min="0" max="100" step="0.01" x-model="step.rate" ::aria-label="'Tax of step ' + (at + 1)" required />
                <button type="button" class="kade-icon-btn kade-icon-btn-danger" x-show="at > 0" @click="steps.splice(at, 1)" title="Take out" aria-label="Take the step out"><i class="ph ph-trash"></i></button></div></template>
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="steps.length < 12" @click="steps.push({ from: '', rate: '' })"><i class="ph ph-plus"></i> Another step</button></div>
        <p class="text-sm text-gray-600">Take the numbers from the table of the revenue authority for one month. Draft salaries are worked out again.</p>
        @include('insurer._buttons', ['modal' => 'newBands', 'label' => 'Save'])
    </form>
</x-modal>
<x-modal id="newRate" icon="ph-percent" title="New percentage" subtitle="Earlier months keep the one they have">
    <form method="POST" action="{{ route('payroll.rates.rate') }}" class="space-y-4">
        @csrf
        <x-field label="Contribution" name="payhead_id" required><x-form.select id="payhead_id" name="payhead_id" required>@foreach($payheads as $payhead)<option value="{{ $payhead->id }}" @selected(old('payhead_id') == $payhead->id)>{{ $payhead->plainName() }}, now {{ $payhead->percentIn($month) }}%</option>@endforeach</x-form.select></x-field>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Percent" name="percent" required><x-form.input type="number" id="percent" name="percent" min="0" max="100" step="0.01" value="{{ old('percent') }}" required /></x-field>
            <x-field label="First month" name="rate_starts" required><x-form.input type="month" id="rate_starts" name="starts" value="{{ old('percent') ? old('starts') : today()->addMonth()->format('Y-m') }}" required /></x-field></div>
        @include('insurer._buttons', ['modal' => 'newRate', 'label' => 'Save'])
    </form>
</x-modal>
@if($errors->hasAny(['from', 'from.*', 'rate.*']))<script>document.addEventListener('DOMContentLoaded', () => openModal('newBands'));</script>@elseif($errors->any())<script>document.addEventListener('DOMContentLoaded', () => openModal('newRate'));</script>@endif
@endsection
