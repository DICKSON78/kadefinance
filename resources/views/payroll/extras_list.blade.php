@extends('layouts.app')

@section('title', 'Overtime and amounts - FedhaDesk')

@section('content')
@php
    $name = \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y');
    $good = $rows->filter(fn ($row) => ($row['problem'] ?? null) === null);
    $takes = fn ($row) => \App\Models\PayrollExtra::takes((string) $row['kind']);
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])
<x-page-head :title="$isFile ? 'Lines in the file' : 'Overtime in the attendance'" :subtitle="'For the salaries of '.$name.'. Nothing is saved yet'">
    <x-slot:actions>
        @unless($isFile)<form method="GET" action="{{ route('payroll.extras.attendance') }}"><x-form.input type="month" name="month" value="{{ $month }}" class="w-44" aria-label="Month" onchange="this.form.submit()" /></form>@endunless
        <a href="{{ route('payroll.index', ['month' => $month]) }}#extras" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    </x-slot:actions>
</x-page-head>
<x-stat-cards :cards="[
    ['ph-users-three', 'Employees', number_format($good->pluck('employee.id')->unique()->count()), 'With something to add'],
    ['ph-clock', 'Hours', number_format($good->sum(fn ($row) => (float) $row['hours']), 2), 'Overtime, nights and rest days'],
    ['ph-coins', 'Amount', 'TZS '.number_format($good->sum(fn ($row) => $takes($row) ? -$row['amount'] : $row['amount'])), 'Added to the gross pay'],
    $isFile ? ['ph-warning-circle', 'With a problem', number_format($rows->count() - $good->count()), 'Left out until they are corrected'] : ['ph-moon', 'At night', number_format($good->where('kind', 'Overtime at night')->sum('hours'), 2), 'Hours after eight in the evening'],
]" />

<form method="POST" action="{{ route('payroll.extras.many') }}" x-data="{ taken: {{ $good->count() }}, count() { this.taken = this.$root.querySelectorAll('[name=\'rows[]\']:checked').length }, all(on) { this.$root.querySelectorAll('[name=\'rows[]\']').forEach(box => box.checked = on); this.count() } }" @change="count()">
    @csrf <input type="hidden" name="payroll_month" value="{{ $month }}">
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">{{ $isFile ? 'Look at every line' : 'Hours beyond the ordinary ones' }}</h2><p class="text-sm text-gray-600"><span x-text="taken">{{ $good->count() }}</span> of {{ $good->count() }} chosen</p></div>
            @if($good->isNotEmpty())<div class="flex flex-wrap gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="all(taken < {{ $good->count() }})" x-text="taken < {{ $good->count() }} ? 'Choose all' : 'Choose none'">Choose none</button><button type="submit" class="kade-btn kade-btn-primary kade-btn-sm" :disabled="taken === 0"><i class="ph ph-check"></i> Add to {{ $name }}</button></div>@endif</div>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th class="w-10" data-mark="none"><span class="sr-only">Take</span></th><th>Employee</th><th>What</th><th class="text-right">Hours</th><th class="text-right">Amount (TZS)</th><th data-mark="none">{{ $isFile ? 'Note' : 'Where from' }}</th></tr></thead>
            <tbody>@forelse($rows as $row)@php $problem = $row['problem'] ?? null; @endphp
                <tr><td>@if($problem === null)<input type="checkbox" name="rows[]" checked aria-label="{{ $row['kind'] }} of {{ $row['employee']->full_name }}" value="{{ json_encode(['employee_id' => $row['employee']->id, 'kind' => $row['kind'], 'hours' => $row['hours'], 'amount' => $row['hours'] === null ? $row['amount'] : null, 'note' => $row['note']]) }}">@else<i class="ph-fill ph-warning-circle text-[#C8432B] text-lg" aria-hidden="true"></i>@endif</td>
                    <td>@if($row['employee'])<x-person :of="$row['employee']" />@else<span class="font-medium">{{ $row['emp_no'] }}</span>@endif</td><td>{{ $row['kind'] }}</td>
                    <td class="text-right tabular-nums">{{ $row['hours'] === null ? '' : (float) $row['hours'] }}</td><td class="text-right tabular-nums font-semibold">{{ is_numeric($row['amount']) ? ($takes($row) ? '-' : '').number_format($row['amount']) : $row['amount'] }}</td>
                    <td class="!whitespace-normal min-w-56">@if($problem)<span class="badge badge-red !whitespace-normal">{{ $problem }}</span>@else{{ $row['note'] }}@endif</td></tr>
            @empty<tr><td colspan="6"><x-empty icon="ph-clock" title="No hours beyond the ordinary ones" subtitle="Both the time of arrival and of departure must be in the attendance." /></td></tr>@endforelse</tbody>
        </table></div>
        @unless($isFile)<p class="px-5 py-4 text-sm text-gray-600 border-t border-gray-100">A break is taken off after five hours of work. Hours after eight in the evening count as night. What you wrote by hand for the month is taken off, and overtime stops at {{ \App\Models\PayrollExtra::OVERTIME_LIMIT }} hours. Take away the mark where nobody asked for the extra hours.</p>@endunless
    </section>
</form>
@endsection
