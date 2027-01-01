@extends('layouts.app')

@section('title', 'Payslip - '.$salary->employee->full_name.' - FedhaDesk')

@section('content')
@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $person = $salary->employee;
    $of = fn (string $type) => $salary->breakdowns->where('type', $type);
@endphp
<x-page-head title="Payslip" :subtitle="e($month.', '.$person->full_name)" :backUrl="$backUrl ?? route('payroll.index', ['month' => $salary->payroll_month])" />
<nav class="flex gap-2 max-w-4xl mx-auto mb-4 no-print" aria-label="Language of the payslip">@foreach(\App\Services\Payslips::LANGUAGES as $key => $name)<a href="{{ request()->fullUrlWithQuery(['lang' => $key]) }}" @class(['kade-chip shrink-0 !px-4 !py-2 !text-sm', 'active' => $language === $key]) @if($language === $key) aria-current="true" @endif><i class="ph ph-translate"></i> {{ $name }}</a>@endforeach</nav>
<article lang="{{ $language }}" class="invoice max-w-4xl mx-auto">
    @include('partials.paper-head', ['title' => $say('Payslip'), 'language' => $language, 'number' => $month.($salary->run ? ', '.$salary->run->run_no : ''), 'pdf' => request()->fullUrlWithQuery(['view' => 'pdf', 'lang' => $language])])
    <dl class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4 px-5 sm:px-7 pb-6">
        @foreach($facts as [$label, $value])
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
    <div class="grid md:grid-cols-2">
        @foreach([['Earnings', 'Earning', 'Total earnings', $salary->gross_pay], ['Deductions', 'Deduction', 'Total deductions', $salary->total_deductions]] as [$title, $type, $sum, $total])
            <table class="invoice-lines self-start [&_td:first-child]:whitespace-normal" data-plain><thead><tr><th>{{ $say($title) }}</th><th class="num">TZS</th></tr></thead><tbody>
                @forelse($of($type) as $line)<tr><td>{{ $say($line->payhead_name) }}</td><td class="num">{{ $n($line->amount) }}</td></tr>@empty<tr><td>{{ $say('None') }}</td><td></td></tr>@endforelse
                <tr class="is-total"><td>{{ $say($sum) }}</td><td class="num">{{ $n($total) }}</td></tr>
            </tbody></table>
        @endforeach
    </div>
    <footer class="grid md:grid-cols-2 gap-8 p-5 sm:p-7">
        <dl class="space-y-1.5">
            @if($of('Statutory')->isNotEmpty())<p class="font-semibold text-sm">{{ $say('Paid by the employer, not taken from pay') }}</p>@endif
            @foreach($of('Statutory') as $line)<div class="flex justify-between gap-4"><dt>{{ $say($line->payhead_name) }}</dt><dd class="tabular-nums">{{ $n($line->amount) }}</dd></div>@endforeach
        </dl>
        <div>
            @if($of('Benefit')->isNotEmpty())<dl class="space-y-1.5 mb-4"><p class="font-semibold text-sm">{{ $say('Taxed with the pay, not paid in money') }}</p>@foreach($of('Benefit') as $line)<div class="flex justify-between gap-4"><dt>{{ $say($line->payhead_name) }}</dt><dd class="tabular-nums">{{ $n($line->amount) }}</dd></div>@endforeach</dl>@endif
            <div class="invoice-due !mt-0"><span>{{ $say('Net pay') }}</span><span class="tabular-nums">TZS {{ $n($salary->net_pay) }}</span></div>
            <p class="text-sm text-gray-600 mt-3">{{ $say($salary->status) }}</p>
        </div>
    </footer>
    <div class="px-5 sm:px-7 pb-7 flex flex-wrap items-end justify-between gap-x-8 gap-y-5">
        <div class="text-sm"><p class="font-semibold mb-2">{{ $say('This year so far') }}, {{ $span }}</p>
            <dl class="flex flex-wrap gap-x-7 gap-y-2">@foreach($sofar as $label => $amount)<div><dt class="text-gray-600">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ number_format($amount) }}</dd></div>@endforeach</dl></div>
        <figure class="text-center"><img src="{{ \App\Support\QrCode::picture($check) }}" alt="QR code of this payslip" class="size-28"><figcaption class="text-xs text-gray-600 mt-1">{{ $say('Scan to check it') }}</figcaption></figure>
    </div>
    <div class="px-5 sm:px-7 pb-7 pt-6 grid sm:grid-cols-3 gap-x-8 gap-y-7 text-sm">
        @foreach(['Employee signature' => '', 'Date' => '', 'For the employer' => $salary->approver?->name] as $label => $name)
            <div><p class="font-semibold h-6">{{ $name }}</p><p class="border-t border-gray-900 pt-1"><b class="font-semibold">{{ $say($label) }}</b></p></div>
        @endforeach
    </div>
</article>
@endsection
