@extends('layouts.app')

@section('title', 'Payroll - FedhaDesk')

@section('content')
@php
    $name = \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y');
    // What still waits in each step is counted on its tab.
    $steps = [
        'prepare' => ['Prepare', 'ph-gear-six', 0], 'check' => ['Check', 'ph-magnifying-glass', $drafts->isNotEmpty() ? $problems->count() : 0],
        'approve' => ['Approve', 'ph-checks', $drafts->count()], 'pay' => ['Pay', 'ph-money', $approved->count()],
    ];
    $done = ['prepare' => $salaries->isNotEmpty(), 'check' => $salaries->isNotEmpty() && ($drafts->isEmpty() || $problems->isEmpty()), 'approve' => $salaries->isNotEmpty() && $drafts->isEmpty(), 'pay' => $paid->isNotEmpty() && $drafts->isEmpty() && $approved->isEmpty()];
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])

<div x-data="{ step: location.hash === '#extras' ? 'prepare' : @js($step) }">
<x-page-head title="Payroll" :subtitle="'Salaries of '.$name">
    <x-slot:actions><form method="GET" action="{{ route('payroll.index') }}" class="flex items-center gap-2"><x-form.input type="month" name="month" value="{{ $month }}" class="w-44" aria-label="Month" onchange="this.form.submit()" /></form></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Active Employees" value="{{ number_format($stats['employees']) }}" hint2="Working here now" />
    <x-stat-card icon="ph-stack" label="Salaries" value="{{ number_format($salaries->where('status', '!=', 'Cancelled')->count()) }}" hint2="Prepared for {{ $name }}" />
    <x-stat-card icon="ph-file-text" label="Gross Pay" value="TZS {{ number_format($stats['gross']) }}" hint2="Before deductions" />
    <x-stat-card icon="ph-money-wavy" label="Net Pay" value="TZS {{ number_format($stats['net']) }}" :hint2="\App\Support\Money::share($stats['net'], $stats['gross'], 'of gross pay')" />
</div>

@if($older->isNotEmpty())
<div class="pay-older"><i class="ph-fill ph-warning-circle"></i><p>Older salaries are still drafts, so they are neither in the books nor paid: @foreach($older as $old => $people)<a href="{{ route('payroll.index', ['month' => $old]) }}">{{ \Carbon\Carbon::createFromFormat('!Y-m', $old)->format('F Y') }} ({{ $people }})</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p></div>
@endif

<div class="flex gap-2 overflow-x-auto pb-2 mb-3" role="tablist" aria-label="Steps of the payroll" x-effect="step; $nextTick(() => { const on = $el.querySelector('[aria-selected=true]'); $el.scrollLeft = on ? on.offsetLeft - $el.offsetLeft - 16 : 0 })">
    @foreach($steps as $key => [$label, $icon, $count])
        <button type="button" role="tab" class="kade-chip shrink-0 !px-4 !py-2 !text-sm" :class="step === '{{ $key }}' && 'active'" :aria-selected="step === '{{ $key }}'" @click="step = '{{ $key }}'"><i class="{{ $done[$key] ? 'ph-fill ph-check-circle' : 'ph '.$icon }}"></i> {{ $label }}@if($count) ({{ $count }})@endif</button>
    @endforeach
</div>

<div x-show="step === 'prepare'" @unless($step === 'prepare') x-cloak @endunless>
    <section class="card mb-4"><div class="card-body flex flex-wrap items-center justify-between gap-4">
        <div><h2 class="font-semibold">{{ $salaries->isEmpty() ? 'Prepare the salaries of '.$name : 'The salaries of '.$name.' are prepared' }}</h2><p class="text-sm text-gray-600">{{ $salaries->isEmpty() ? 'A draft is made for everybody who worked in the month.' : 'Somebody added later gets a draft when you prepare again. The others stay.' }}</p></div>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('payroll.process') }}">@csrf<input type="hidden" name="payroll_month" value="{{ $month }}"><button type="submit" class="kade-btn {{ $salaries->isEmpty() ? 'kade-btn-primary' : 'kade-btn-outline' }}"><i class="ph ph-gear-six"></i> {{ $salaries->isEmpty() ? 'Run payroll' : 'Prepare again' }}</button></form>
            @if($drafts->isNotEmpty())<form method="POST" action="{{ route('payroll.recalculate') }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="kade-btn kade-btn-outline" title="After changing attendance or leave"><i class="ph ph-arrows-clockwise"></i> Work out again</button></form>@endif
            @if($salaries->isNotEmpty())<button type="button" class="kade-btn kade-btn-primary" @click="step = 'check'">Check them <i class="ph ph-arrow-right"></i></button>@endif
        </div></div></section>
    @include('payroll._extras')
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">All months</h2></div>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th>Run no</th><th>Month</th><th class="text-right">Employees</th><th class="text-right">Gross</th><th class="text-right">Deductions</th><th class="text-right">Net</th><th data-mark="none">Where it stands</th></tr></thead>
            <tbody>@forelse($runs as $run)@php $state = $states->get($run->id, collect()); @endphp
                <tr><td><a href="{{ route('payroll.index', ['month' => $run->payroll_month]) }}" class="font-medium hover:underline">{{ $run->run_no }}</a></td><td>{{ $run->payroll_month }}</td><td class="text-right tabular-nums">{{ $run->total_employees }}</td><td class="text-right tabular-nums">{{ number_format($run->total_gross) }}</td><td class="text-right tabular-nums">{{ number_format($run->total_deductions) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($run->total_net) }}</td>
                    <td><div class="flex flex-wrap gap-1.5">@foreach(['Draft' => 'amber', 'Approved' => 'blue', 'Paid' => 'green'] as $status => $tone)@if($state->get($status))<span class="badge badge-{{ $tone }}">{{ $state->get($status) }} {{ strtolower($status) }}</span>@endif @endforeach</div></td></tr>
            @empty<tr><td colspan="7"><x-empty icon="ph-calendar-blank" title="No payroll yet" /></td></tr>@endforelse</tbody>
        </table></div>
    </section>
</div>

<div x-show="step === 'check'" @unless($step === 'check') x-cloak @endunless>
@if($problems->isNotEmpty())
<section class="card mb-4">
    <div class="card-header"><div><h2 class="font-semibold">Look at these before you approve</h2><p class="text-sm text-gray-600">{{ $problems->count() }} of {{ $employees->count() }} employees of {{ $name }} need a look</p></div></div>
    <div class="overflow-x-auto"><table class="kade-table">
        <thead><tr><th>Employee</th><th>What to look at</th><th></th></tr></thead>
        <tbody>@foreach($problems as $row)
            <tr><td><x-person :of="$row['employee']" /></td><td><div class="flex flex-wrap gap-1.5">@foreach($row['problems'] as $one)<span class="badge {{ Str::contains($one, ['counted', 'asic salary', 'Same ', 'Takes home']) ? 'badge-red' : 'badge-amber' }} !whitespace-normal">{{ $one }}</span>@endforeach</div></td>
                <td><div class="flex justify-end gap-1.5">@if($row['statutory'])<form method="POST" action="{{ route('payroll.add_statutory', $row['employee']) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Count them</button></form>@endif @can('hr.manage')<a href="{{ route('hr.staff.show', $row['employee']) }}#pay" class="kade-btn kade-btn-outline kade-btn-xs">Open the file</a>@endcan</div></td></tr>
        @endforeach</tbody>
    </table></div>
</section>
@else
<section class="card mb-4"><x-empty icon="ph-seal-check" title="Nothing is missing" subtitle="Everybody has an account, the numbers of the law and a salary that makes sense." /></section>
@endif
@if($salaries->isNotEmpty())
<section class="card">
    <div class="card-header"><div><h2 class="font-semibold">Different from the month before</h2><p class="text-sm text-gray-600">The largest change first</p></div><a href="{{ route('payroll.reports', ['changes', 'month' => $month]) }}" class="text-sm font-medium text-[#4E5186] hover:underline">Full report</a></div>
    <div class="overflow-x-auto"><table class="kade-table">
        <thead><tr><th>Employee</th><th class="text-right">Net before</th><th class="text-right">Net now</th><th class="text-right">Change</th><th data-mark="none">Why</th></tr></thead>
        <tbody>@forelse($changes as $row)<tr><td><x-person :of="$row['person']" /></td><td class="text-right tabular-nums">{{ number_format($row['cells']['Net before']) }}</td><td class="text-right tabular-nums">{{ number_format($row['cells']['Net now']) }}</td><td class="text-right tabular-nums font-semibold" style="color:{{ $row['cells']['Change'] < 0 ? '#C8432B' : '#1B7F52' }}">{{ $row['cells']['Change'] > 0 ? '+' : '' }}{{ number_format($row['cells']['Change']) }}</td><td class="text-sm !whitespace-normal min-w-56">{{ implode(', ', $row['why']) }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-equals" title="Nothing changed" subtitle="Every salary is the same as the month before." /></td></tr>@endforelse</tbody>
    </table></div>
    @if($drafts->isNotEmpty())<div class="px-5 py-4 flex justify-end border-t border-gray-100"><button type="button" class="kade-btn kade-btn-primary" @click="step = 'approve'">Go on to approve <i class="ph ph-arrow-right"></i></button></div>@endif
</section>
@endif
</div>

<div x-show="step === 'approve'" @unless($step === 'approve') x-cloak @endunless>
    @includeWhen($signing, 'signings._steps', ['state' => $signing, 'what' => 'Salaries of '.$month.', TZS '.number_format($drafts->sum('net_pay')).' net'])
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">Salaries to approve</h2><p class="text-sm text-gray-600">{{ $drafts->isEmpty() ? 'Nothing waits' : 'TZS '.number_format($drafts->sum('net_pay')).' net. Approving writes them in the books.' }}</p></div>
            <div class="flex flex-wrap gap-2">
            @foreach($papers as $paper)<a href="{{ route('approvals.paper', $paper) }}" data-look="pdf" data-look-url="{{ route('approvals.paper', $paper) }}" data-look-name="Signed salaries" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-signature"></i> Signed PDF{{ $papers->count() > 1 ? ', '.$paper->completed_at->format('d M') : '' }}</a>@endforeach
            @if($drafts->isNotEmpty() && ! $signing)<form method="POST" action="{{ route('payroll.approve_all') }}" data-confirm="Approve {{ $drafts->count() }} salaries, TZS {{ number_format($drafts->sum('net_pay')) }} net, and post them to accounting?">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="kade-btn kade-btn-primary"><i class="ph ph-checks"></i> Approve all {{ $drafts->count() }}</button></form>@endif
            </div></div>
        @include('payroll._salary_rows', ['rows' => $salaries->whereIn('status', ['Draft', 'Cancelled']), 'empty' => $salaries->isEmpty() ? ['No salaries for '.$name, 'Prepare them first.'] : ['All are approved', 'Go on to pay them.']])
    </section>
</div>

<div x-show="step === 'pay'" @unless($step === 'pay') x-cloak @endunless>
    <section class="card mb-4">
        <div class="card-header"><div><h2 class="font-semibold">To pay</h2><p class="text-sm text-gray-600">{{ $approved->isEmpty() ? 'Nobody waits for money' : $approved->count().' people, TZS '.number_format($approved->sum('net_pay')) }}</p></div>
            @if($approved->isNotEmpty())<div class="flex flex-wrap gap-2">
            <a href="{{ route('payroll.bank_file', ['month' => $month, 'format' => 'csv']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Approved salaries not paid yet, for the bank">
                <i class="ph ph-file-csv"></i> Bank File
            </a>
            <a href="{{ route('payroll.bank_file', ['month' => $month, 'format' => 'txt']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="The same list as plain text">
                <i class="ph ph-file-text"></i> TXT
            </a>
            <a href="{{ route('payroll.bank_file', ['month' => $month, 'format' => 'phone']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Approved salaries not paid yet, for a mobile money bulk payment">
                <i class="ph ph-device-mobile"></i> Phone File
            </a>
            </div>@endif</div>
        @if($approved->isNotEmpty())<div class="px-5 py-3 flex flex-wrap items-center gap-3 border-b border-gray-100">
        <form method="POST" action="{{ route('payroll.pay_all') }}" class="flex items-center gap-2" data-confirm="Mark {{ $approved->count() }} salaries, TZS {{ number_format($approved->sum('net_pay')) }}, as paid?">
            @csrf <input type="hidden" name="month" value="{{ $month }}">
            <x-form.select name="payment_mode" class="!py-1.5 !text-xs" aria-label="Pay all from"><option value="Own">Each their own way</option>@foreach(['Bank', 'Cash', 'Mobile Money'] as $mode)<option value="{{ $mode }}">All by {{ $mode }}</option>@endforeach</x-form.select>
            <button class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-check-circle"></i> Pay all {{ $approved->count() }} approved</button>
        </form>
        <p class="text-sm text-gray-600">@foreach($waiting['methods'] as $method => [$people, $sum]){{ \App\Support\MoneyPlaces::METHODS[$method] ?? $method }}: {{ $people }}, TZS {{ number_format($sum) }}{{ $loop->last ? '.' : ';' }} @endforeach @if($waiting['without']->isNotEmpty())<strong style="color:#C8432B">No account or phone number: {{ $waiting['without']->map(fn ($salary) => $salary->employee?->full_name)->join(', ') }}.</strong>@endif</p>
        </div>@endif
        @include('payroll._salary_rows', ['rows' => $approved, 'empty' => $paid->isNotEmpty() ? ['Everybody is paid', 'The payslips are below.'] : ['Nothing to pay yet', 'Approve the salaries first.']])
    </section>
    @if($paid->isNotEmpty())
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">Paid</h2><p class="text-sm text-gray-600">{{ $paid->count() }} people, TZS {{ number_format($paid->sum('net_pay')) }}. Every payment goes with its payslip</p></div>
            <div class="flex flex-wrap gap-2">
                @if($onPaper > 0)<a href="{{ route('payroll.slips', ['month' => $month, 'only' => 'paper']) }}" data-look="pdf" data-look-url="{{ route('payroll.slips', ['month' => $month, 'only' => 'paper']) }}" data-look-language="{{ $slipLanguage }}" data-look-name="Payslips to print, {{ $name }}" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-printer"></i> Print for {{ $onPaper }} without email</a>@endif
                <a href="{{ route('payroll.slips', ['month' => $month]) }}" data-look="pdf" data-look-url="{{ route('payroll.slips', ['month' => $month]) }}" data-look-language="{{ $slipLanguage }}" data-look-name="Payslips, {{ $name }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-files"></i> All payslips</a>
                <form method="POST" action="{{ route('payroll.slips.send') }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="kade-btn kade-btn-outline kade-btn-sm" title="To everybody it has not reached"><i class="ph ph-paper-plane-tilt"></i> Send payslips</button></form>
            </div></div>
        @include('payroll._salary_rows', ['rows' => $paid, 'empty' => ['', '']])
    </section>
    @endif
</div>
</div>

<x-reason-form id="reopenSalary" title="Make the salary a draft again" subtitle="Its journal is taken out of the books and it can be corrected" label="Make it a draft" />
<x-reason-form id="unpaySalary" title="Take the payment back" subtitle="The salary is owed again until it is paid" label="Take back" />
@endsection
