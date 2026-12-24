@extends('layouts.app')

@section('title', 'Statutory Returns - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $sums = collect($columns)->map(fn ($label, $category) => $rows->sum(fn ($row) => $row['amounts']->get($category, 0)));
    $bodies = ['PAYE and SDL to TRA' => ['stat-paye', 'stat-emp-sdl'], 'NSSF, both shares' => ['stat-nssf-emp', 'stat-emp-nssf'], 'WCF' => ['stat-emp-wcf']];
    $label = \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y');
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])

<x-page-head title="Statutory returns" subtitle="What is due to TRA, NSSF and WCF for the month" />

<form method="GET" class="card p-4 mb-4 flex flex-wrap items-end gap-3 no-print">
    <div class="w-48"><label class="form-label" for="month">Month</label><x-form.input type="month" id="month" name="month" value="{{ $month }}" /></div>
    <button type="submit" class="kade-btn kade-btn-primary">Show</button>
</form>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-users-three" label="Employees" :value="number_format($rows->count())" :hint2="$label" />
    @foreach($bodies as $body => $parts)
        <x-stat-card icon="{{ ['ph-bank', 'ph-shield-check', 'ph-first-aid-kit'][$loop->index] }}" :label="$body" :value="Money::short($sums->only($parts)->sum())" />
    @endforeach
</div>

<x-statement title="Statutory returns" :period="$label">
    <table class="invoice-lines">
        <thead><tr><th>Employee</th><th class="num">Gross pay</th>@foreach($columns as $column)<th class="num">{{ $column }}</th>@endforeach<th class="num">Total</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ trim(($row['employee']?->first_name ?? '').' '.($row['employee']?->last_name ?? '')) ?: $row['employee']?->emp_no }}</td>
                    <td class="num">{{ number_format($row['gross']) }}</td>
                    @foreach($columns as $category => $column)<td class="num">{{ number_format($row['amounts']->get($category, 0)) }}</td>@endforeach
                    <td class="num font-medium">{{ number_format($row['amounts']->only(array_keys($columns))->sum()) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 3 }}"><x-empty icon="ph-file-text" title="No approved salaries for {{ $label }}" subtitle="Process and approve the payroll of this month first." /></td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
            <tfoot><tr class="is-grand"><td>Total</td><td class="num">{{ number_format($rows->sum('gross')) }}</td>@foreach($sums as $sum)<td class="num">{{ number_format($sum) }}</td>@endforeach<td class="num">{{ number_format($sums->sum()) }}</td></tr></tfoot>
        @endif
    </table>
    <x-slot:footer>The employee shares were kept back from salaries; the employer shares are a cost on top. Record the payment under Expenses against the matching debt account.</x-slot:footer>
</x-statement>
@endsection
