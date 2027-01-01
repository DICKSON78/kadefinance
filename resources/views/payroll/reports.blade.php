@extends('layouts.app')

@section('title', 'Payroll reports - FedhaDesk')

@section('content')
@php
    $reports = \App\Http\Controllers\PayrollReportController::REPORTS;
    $total = fn (string $column) => $rows->sum(fn ($row) => $row['cells'][$column] ?? 0);
    $changes = $report === 'changes';
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])
<x-page-head title="Payroll reports" subtitle="Who was paid what, what changed and why" />

<div class="flex flex-wrap items-end justify-between gap-3 mb-4 no-print">
    <div class="flex flex-wrap gap-2">
        @foreach($reports as $key => $label)<a href="{{ route('payroll.reports', ['report' => $key] + ($key === 'year' ? ['year' => $year] : ['month' => $month])) }}" class="kade-chip !px-4 !py-2 !text-sm {{ $report === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach
    </div>
    <form method="GET" class="flex items-end gap-2">
        @if($report === 'year')
            <x-form.input type="number" name="year" min="2000" max="2100" value="{{ $year }}" aria-label="Year" class="w-28" />
        @else
            <x-form.input type="month" name="month" value="{{ $month }}" aria-label="Month" class="w-44" />
        @endif
        <button type="submit" class="kade-btn kade-btn-primary">Show</button>
    </form>
</div>

<x-statement :title="$reports[$report]" :period="$period">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['csv' => 1]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> Excel (CSV)</a></x-slot:actions>
    <table class="invoice-lines [&_td]:whitespace-nowrap [&_th]:align-bottom">
        <thead><tr><th>{{ $report === 'cost' ? 'Department' : 'Employee' }}</th>@foreach($columns as $column)<th class="num">{{ $column }}</th>@endforeach @if($changes)<th class="!text-left">Why</th>@endif</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>@if($row['person'])<x-person :of="$row['person']" />@else<strong class="font-semibold">{{ $row['employee'] }}</strong><span class="block text-xs text-gray-600">{{ $row['number'] }}</span>@endif</td>
                    @foreach($columns as $column)<td class="num {{ in_array($column, ['Gross', 'Net', 'Change', 'Full cost'], true) ? 'font-semibold' : '' }}">{{ number_format($row['cells'][$column] ?? 0) }}</td>@endforeach
                    @if($changes)<td class="!whitespace-normal !text-left min-w-64">{{ implode(', ', $row['why']) }}</td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 2 }}"><x-empty icon="ph-file-text" :title="$changes ? 'Nothing changed' : 'No salaries for '.$period" :subtitle="$changes ? 'Every salary is the same as the month before.' : 'Run the payroll first.'" /></td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())<tfoot><tr class="is-grand"><td>Total</td>@foreach($columns as $column)<td class="num">{{ $column === 'Months' ? '' : number_format($total($column)) }}</td>@endforeach @if($changes)<td></td>@endif</tr></tfoot>@endif
    </table>
    <x-slot:footer>{{ ['register' => 'Drafts are included until they are cancelled. Amounts after Net are paid by the employer on top of the salaries.', 'cost' => 'Drafts are included. The full cost is the gross pay with NSSF, SDL and WCF of the employer on top.', 'changes' => 'Net pay of the two months, drafts included.', 'year' => 'Approved and paid salaries only. Taxable pay is known for salaries worked out since this report was added.'][$report] }}</x-slot:footer>
</x-statement>
@endsection
