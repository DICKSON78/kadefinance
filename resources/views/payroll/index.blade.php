@extends('layouts.app')

@section('title', 'Payroll - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'payroll'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-money"></i>
        </div>
        <div>
            <h1>Payroll</h1>
            <p class="subtitle">Monthly salary processing for {{ $stats['month'] }}</p>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-users-three" label="Active Employees" value="{{ number_format($stats['employees']) }}" hint2="Working here now" />
    <x-stat-card icon="ph-stack" label="{{ $stats['month'] }} Salaries" value="{{ number_format($salaries->count()) }}" hint2="Prepared so far" />
    <x-stat-card icon="ph-file-text" label="Gross Pay" value="TZS {{ number_format($stats['gross']) }}" hint2="Before deductions" />
    <x-stat-card icon="ph-money-wavy" label="Net Pay" value="TZS {{ number_format($stats['net']) }}" :hint2="\App\Support\Money::share($stats['net'], $stats['gross'], 'of gross pay')" />
</div>

<!-- Process Run + Filter -->
<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Process Payroll</h3>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('payroll.process') }}" class="flex flex-wrap items-end gap-4">
            @csrf
            <div class="w-56">
                <label class="form-label">Payroll Month</label>
                <x-form.input type="month" name="payroll_month" value="{{ $month }}" max="{{ today()->addMonthNoOverflow()->format('Y-m') }}" required/>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Run payroll for this month? Salary drafts will be created for each active employee.">
                <i class="ph ph-gear-six"></i> Run Payroll
            </button>
            <span class="text-xs text-gray-400">Drafts are created first. Check them, then approve and pay them below.</span>
        </form>
    </div>
</div>

@if($problems->isNotEmpty() && ($salaries->isEmpty() || $salaries->contains('status', 'Draft')))
<section class="card mb-6">
    <div class="card-header"><div><h2 class="font-semibold">Look at these before you approve</h2><p class="text-sm text-gray-600">{{ $problems->count() }} of {{ $employees->count() }} employees of {{ $month }} have something missing</p></div></div>
    <div class="overflow-x-auto"><table class="kade-table">
        <thead><tr><th>Employee</th><th>What is missing</th><th></th></tr></thead>
        <tbody>@foreach($problems as $row)
            <tr><td><x-person :of="$row['employee']" /></td><td><div class="flex flex-wrap gap-1.5">@foreach($row['problems'] as $one)<span class="badge {{ str_contains($one, 'counted') || str_contains($one, 'salary') ? 'badge-red' : 'badge-amber' }} !whitespace-normal">{{ $one }}</span>@endforeach</div></td>
                <td><div class="flex justify-end gap-1.5">@if($row['statutory'])<form method="POST" action="{{ route('payroll.add_statutory', $row['employee']) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Count them</button></form>@endif @can('hr.manage')<a href="{{ route('hr.staff.show', $row['employee']) }}#pay" class="kade-btn kade-btn-outline kade-btn-xs">Open the file</a>@endcan</div></td></tr>
        @endforeach</tbody>
    </table></div>
</section>
@endif
@includeWhen($signing, 'signings._steps', ['state' => $signing, 'what' => 'Salaries of '.$month.', TZS '.number_format($salaries->where('status', 'Draft')->sum('net_pay')).' net'])
@include('payroll._extras')

<!-- Salaries -->
<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
            <i class="ph ph-list-bullets text-sm" style="color:#4E5186;"></i> Salaries — {{ $month }}
        </h3>
        <form method="GET" action="{{ route('payroll.index') }}" class="flex flex-wrap items-center gap-2">
            <x-form.input type="month" name="month" value="{{ request('month', $month) }}" class="w-44"/>
            <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm" title="Filter"><i class="ph ph-arrows-clockwise"></i></button>
            <span class="h-5 w-px bg-gray-200 hidden sm:block"></span>
            <a href="{{ route('payroll.bank_file', ['month' => request('month', $month), 'format' => 'csv']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Approved salaries not paid yet, for the bank">
                <i class="ph ph-file-csv"></i> Bank File
            </a>
            <a href="{{ route('payroll.bank_file', ['month' => request('month', $month), 'format' => 'txt']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="The same list as plain text">
                <i class="ph ph-file-text"></i> TXT
            </a>
            <a href="{{ route('payroll.bank_file', ['month' => request('month', $month), 'format' => 'phone']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Approved salaries not paid yet, for a mobile money bulk payment">
                <i class="ph ph-device-mobile"></i> Phone File
            </a>
            @foreach($papers as $paper)<a href="{{ route('approvals.paper', $paper) }}" data-look="pdf" data-look-url="{{ route('approvals.paper', $paper) }}" data-look-name="Signed salaries" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-signature"></i> Signed PDF{{ $papers->count() > 1 ? ', '.$paper->completed_at->format('d M') : '' }}</a>@endforeach
        </form>
    </div>
    @php $drafts = $salaries->where('status', 'Draft'); $toPay = $salaries->where('status', 'Approved'); @endphp
    @if($drafts->isNotEmpty() || $toPay->isNotEmpty())
    <div class="px-5 py-3 flex flex-wrap items-center gap-3 border-b border-gray-100">
        @if($drafts->isNotEmpty())
        <form method="POST" action="{{ route('payroll.recalculate') }}">
            @csrf <input type="hidden" name="month" value="{{ $month }}">
            <button class="kade-btn kade-btn-outline kade-btn-sm" title="After changing attendance or leave"><i class="ph ph-arrows-clockwise"></i> Work out again</button>
        </form>
        @unless($signing)<form method="POST" action="{{ route('payroll.approve_all') }}" data-confirm="Approve {{ $drafts->count() }} salaries, TZS {{ number_format($drafts->sum('net_pay')) }} net, and post them to accounting?">
            @csrf <input type="hidden" name="month" value="{{ $month }}">
            <button class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-checks"></i> Approve all {{ $drafts->count() }} drafts</button>
        </form>@endunless
        @endif
        @if($toPay->isNotEmpty())
        <form method="POST" action="{{ route('payroll.pay_all') }}" class="flex items-center gap-2" data-confirm="Mark {{ $toPay->count() }} salaries, TZS {{ number_format($toPay->sum('net_pay')) }}, as paid?">
            @csrf <input type="hidden" name="month" value="{{ $month }}">
            <x-form.select name="payment_mode" class="!py-1.5 !text-xs" aria-label="Pay all from"><option value="Own">Each their own way</option>@foreach(['Bank', 'Cash', 'Mobile Money'] as $mode)<option value="{{ $mode }}">All by {{ $mode }}</option>@endforeach</x-form.select>
            <button class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-check-circle"></i> Pay all {{ $toPay->count() }} approved</button>
        </form>
        <p class="text-sm text-gray-600">@foreach($waiting['methods'] as $method => [$people, $sum]){{ \App\Support\MoneyPlaces::METHODS[$method] ?? $method }}: {{ $people }}, TZS {{ number_format($sum) }}{{ $loop->last ? '.' : ';' }} @endforeach @if($waiting['without']->isNotEmpty())<strong style="color:#C8432B">No account or phone number: {{ $waiting['without']->map(fn ($salary) => $salary->employee?->full_name)->join(', ') }}.</strong>@endif</p>
        @endif
    </div>
    @endif
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Days (P/L)</th>
                    <th class="text-right">Earnings</th>
                    <th class="text-right">Deductions</th>
                    <th class="text-right">Gross</th>
                    <th class="text-right">Net Pay</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($salaries as $salary)
                <tr>
                    <td><x-person :of="$salary->employee" :sub="$salary->employee?->designation" /></td>
                    <td class="text-gray-500 text-sm">{{ $salary->present_days }}/{{ $salary->working_days }}
                        @if($salary->lop_days > 0)<span class="text-red-500"> (LOP {{ $salary->lop_days }})</span>@endif
                    </td>
                    <td class="text-right text-gray-700">TZS {{ number_format($salary->total_earnings) }}</td>
                    <td class="text-right text-gray-700">TZS {{ number_format($salary->total_deductions) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($salary->gross_pay) }}</td>
                    <td class="text-right font-semibold" style="color:#4E5186;">TZS {{ number_format($salary->net_pay) }}</td>
                    <td>
                        @php $m = ['Draft'=>'amber','Approved'=>'blue','Paid'=>'green','Cancelled'=>'gray']; @endphp
                        <span class="badge badge-{{ $m[$salary->status] ?? 'gray' }}">{{ $salary->status }}</span>
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('payroll.payslip', $salary) }}" data-look="pdf" data-look-url="{{ route('payroll.payslip', [$salary, 'view' => 'pdf']) }}" data-look-name="Payslip, {{ $salary->employee->full_name }}, {{ $salary->payroll_month }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Payslip"><i class="ph ph-file-text"></i></a>
                            @if($salary->status === 'Draft')
                            @unless($signing)<form method="POST" action="{{ route('payroll.salary.approve', $salary) }}" data-confirm="Approve and post {{ $salary->employee?->full_name }}'s salary to accounting?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm" title="Approve & Post"><i class="ph ph-check"></i></button>
                            </form>@endunless
                            <form method="POST" action="{{ route('payroll.salary.cancel', $salary) }}" data-confirm="Cancel this draft salary?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm" title="Cancel"><i class="ph ph-x"></i></button>
                            </form>
                            @elseif($salary->status === 'Approved')
                            <form method="POST" action="{{ route('payroll.salary.paid', $salary) }}" class="flex items-center gap-1">
                                @csrf
                                <x-form.select name="payment_mode" class="!py-1 !text-xs" aria-label="Paid from">
                                    @foreach(['Bank', 'Cash', 'Mobile Money'] as $mode)
                                        <option @selected(str_replace('_', ' ', (string) $salary->employee?->pay_method) === $mode)>{{ $mode }}</option>
                                    @endforeach
                                </x-form.select>
                                <button class="kade-btn kade-btn-primary kade-btn-sm" title="Mark Paid"><i class="ph ph-check-circle"></i> Paid</button>
                            </form>
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" title="Make it a draft again" aria-label="Make the salary of {{ $salary->employee?->full_name }} a draft again" onclick="askReason('reopenSalary', @js(route('payroll.salary.reopen', $salary)), @js($salary->employee?->full_name.', '.$salary->payroll_month))"><i class="ph ph-arrow-counter-clockwise"></i></button>
                            @elseif($salary->status === 'Paid')
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" title="Take the payment back" aria-label="Take back the payment to {{ $salary->employee?->full_name }}" onclick="askReason('unpaySalary', @js(route('payroll.salary.unpay', $salary)), @js($salary->employee?->full_name.', TZS '.number_format($salary->net_pay)))"><i class="ph ph-arrow-counter-clockwise"></i></button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="ph ph-money text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No salaries for {{ $month }}. Click <strong>Run Payroll</strong> to process.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<x-reason-form id="reopenSalary" title="Make the salary a draft again" subtitle="Its journal is taken out of the books and it can be corrected" label="Make it a draft" />
<x-reason-form id="unpaySalary" title="Take the payment back" subtitle="The salary is owed again until it is paid" label="Take back" />

<!-- Runs -->
<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Recent Payroll Runs</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Run No</th>
                    <th>Month</th>
                    <th class="text-right">Employees</th>
                    <th class="text-right">Gross</th>
                    <th class="text-right">Deductions</th>
                    <th class="text-right">Net</th>
                    <th>Status</th>
                    <th>Processed At</th>
                </tr>
            </thead>
            <tbody>
                @forelse($runs as $run)
                <tr>
                    <td class="font-mono text-xs text-gray-600">{{ $run->run_no }}</td>
                    <td class="font-semibold text-gray-900">{{ $run->payroll_month }}</td>
                    <td class="text-right text-gray-600">{{ $run->total_employees }}</td>
                    <td class="text-right">TZS {{ number_format($run->total_gross) }}</td>
                    <td class="text-right">TZS {{ number_format($run->total_deductions) }}</td>
                    <td class="text-right font-semibold" style="color:#4E5186;">TZS {{ number_format($run->total_net) }}</td>
                    <td><span class="badge badge-green">{{ $run->status }}</span></td>
                    <td class="text-gray-400 text-sm">{{ $run->processed_at?->format('d M Y H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center py-8 text-gray-400">No payroll runs recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($departments->isNotEmpty())
<section class="card mt-6">
    <div class="card-header"><h2 class="font-semibold">{{ $month }} by department</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Department</th><th class="text-right">Employees</th><th class="text-right">Gross</th><th class="text-right">Deductions</th><th class="text-right">Net</th></tr></thead>
            <tbody>
                @foreach($departments as $department => $rows)
                    <tr><td class="font-medium">{{ $department }}</td><td class="text-right tabular-nums">{{ $rows->count() }}</td><td class="text-right tabular-nums">{{ number_format($rows->sum('gross_pay')) }}</td><td class="text-right tabular-nums">{{ number_format($rows->sum('total_deductions')) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($rows->sum('net_pay')) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endsection
