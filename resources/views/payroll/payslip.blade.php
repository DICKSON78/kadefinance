@extends('layouts.app')

@section('title', 'Payslip - '.$salary->employee->full_name.' - FedhaDesk')

@section('content')
@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $person = $salary->employee;
    $month = \Carbon\Carbon::createFromFormat('!Y-m', $salary->payroll_month)->format('F Y');
    $of = fn (string $type) => $salary->breakdowns->where('type', $type);
@endphp
<x-page-head title="Payslip" :subtitle="e($month.', '.$person->full_name)" :backUrl="$backUrl ?? route('payroll.index', ['month' => $salary->payroll_month])" />
<article class="invoice max-w-4xl mx-auto">
    @include('partials.paper-head', ['title' => 'Payslip', 'number' => $month.($salary->run ? ', '.$salary->run->run_no : ''), 'pdf' => request()->fullUrlWithQuery(['view' => 'pdf'])])
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 px-5 sm:px-7 pb-6">
        @foreach(['Employee' => $person->full_name, 'Number' => $person->emp_no, 'Position' => $person->designation, 'Department' => $person->department, 'Paid to' => $person->payPlace(), 'Days worked, not paid' => $salary->present_days.', '.$salary->lop_days] as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
        @endforeach
    </dl>
    <div class="grid md:grid-cols-2">
        @foreach(['Earnings' => ['Earning', 'Gross pay', $salary->gross_pay], 'Deductions' => ['Deduction', 'Total deductions', $salary->total_deductions]] as $title => [$type, $sum, $total])
            <table class="invoice-lines" data-plain><thead><tr><th>{{ $title }}</th><th class="num">TZS</th></tr></thead><tbody>
                @forelse($of($type) as $line)<tr><td>{{ $line->payhead_name }}</td><td class="num">{{ $n($line->amount) }}</td></tr>@empty<tr><td>None</td><td></td></tr>@endforelse
                <tr class="is-total"><td>{{ $sum }}</td><td class="num">{{ $n($total) }}</td></tr>
            </tbody></table>
        @endforeach
    </div>
    <footer class="grid md:grid-cols-2 gap-8 p-5 sm:p-7">
        <dl class="space-y-1.5">
            @if($of('Statutory')->isNotEmpty())<p class="font-semibold text-sm">Paid by the employer, not taken from pay</p>@endif
            @foreach($of('Statutory') as $line)<div class="flex justify-between gap-4"><dt>{{ $line->payhead_name }}</dt><dd class="tabular-nums">{{ $n($line->amount) }}</dd></div>@endforeach
        </dl>
        <div>
            @if($of('Benefit')->isNotEmpty())<dl class="space-y-1.5 mb-4"><p class="font-semibold text-sm">Taxed with the pay, not paid in money</p>@foreach($of('Benefit') as $line)<div class="flex justify-between gap-4"><dt>{{ $line->payhead_name }}</dt><dd class="tabular-nums">{{ $n($line->amount) }}</dd></div>@endforeach</dl>@endif
            <div class="invoice-due !mt-0"><span>Net pay</span><span class="tabular-nums">TZS {{ $n($salary->net_pay) }}</span></div>
            <p class="text-sm text-gray-600 mt-3">{{ $salary->status }}{{ $salary->payment_date ? ' on '.$salary->payment_date->format('d M Y').' by '.str_replace('_', ' ', (string) $salary->payment_mode) : '' }}</p>
        </div>
    </footer>
</article>
@endsection
