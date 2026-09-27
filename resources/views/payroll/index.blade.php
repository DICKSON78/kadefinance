@extends('layouts.app')

@section('title', 'Payroll - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'payroll'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-money-check-alt"></i>
        </div>
        <div>
            <h1>Payroll</h1>
            <p class="subtitle">Monthly salary processing for {{ $stats['month'] }}</p>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-users" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Active Employees</p>
            <p class="stat-value">{{ number_format($stats['employees']) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-layer-group" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">{{ $stats['month'] }} Salaries</p>
            <p class="stat-value">{{ number_format($salaries->count()) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(59,130,246,0.1);"><i class="fas fa-file-invoice" style="color:#3b82f6;"></i></div>
        <div>
            <p class="stat-label">Gross Pay</p>
            <p class="stat-value">TZS {{ number_format($stats['gross']) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(34,197,94,0.12);"><i class="fas fa-hand-holding-usd" style="color:#22c55e;"></i></div>
        <div>
            <p class="stat-label">Net Pay</p>
            <p class="stat-value" style="color:#15803d;">TZS {{ number_format($stats['net']) }}</p>
        </div>
    </div>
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
                <x-form.input type="month" name="payroll_month" value="{{ $month }}" required/>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Run payroll for this month? Salary drafts will be created for each active employee.">
                <i class="fas fa-cogs"></i> Run Payroll
            </button>
            <span class="text-xs text-gray-400">Draft salaries are created; approve individually to post to accounting.</span>
        </form>
    </div>
</div>

<!-- Salaries -->
<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
            <i class="fas fa-list text-sm" style="color:#800020;"></i> Salaries — {{ $month }}
        </h3>
        <form method="GET" action="{{ route('payroll.index') }}" class="flex flex-wrap items-center gap-2">
            <x-form.input type="month" name="month" value="{{ request('month', $month) }}" class="w-44"/>
            <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm" title="Filter"><i class="fas fa-sync"></i></button>
            <span class="h-5 w-px bg-gray-200 hidden sm:block"></span>
            <a href="{{ route('payroll.bank_file', ['month' => request('month', $month), 'format' => 'csv']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Download bank bulk-upload CSV (approved/paid salaries)">
                <i class="fas fa-file-csv"></i> Bank File
            </a>
            <a href="{{ route('payroll.bank_file', ['month' => request('month', $month), 'format' => 'txt']) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Download fixed-width bank payment file">
                <i class="fas fa-file-alt"></i> TXT
            </a>
        </form>
    </div>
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
                    <td class="font-semibold text-gray-900">
                        {{ $salary->employee?->full_name }}
                        <span class="block text-xs text-gray-400">{{ $salary->employee?->designation }}</span>
                    </td>
                    <td class="text-gray-500 text-sm">{{ $salary->present_days }}/{{ $salary->working_days }}
                        @if($salary->lop_days > 0)<span class="text-red-500"> (LOP {{ $salary->lop_days }})</span>@endif
                    </td>
                    <td class="text-right text-gray-700">TZS {{ number_format($salary->total_earnings) }}</td>
                    <td class="text-right text-gray-700">TZS {{ number_format($salary->total_deductions) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($salary->gross_pay) }}</td>
                    <td class="text-right font-semibold" style="color:#800020;">TZS {{ number_format($salary->net_pay) }}</td>
                    <td>
                        @php $m = ['Draft'=>'amber','Approved'=>'blue','Paid'=>'green','Cancelled'=>'gray']; @endphp
                        <span class="badge badge-{{ $m[$salary->status] ?? 'gray' }}">{{ $salary->status }}</span>
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('payroll.payslip', $salary) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Payslip"><i class="fas fa-file-invoice"></i></a>
                            @if($salary->status === 'Draft')
                            <form method="POST" action="{{ route('payroll.salary.approve', $salary) }}" data-confirm="Approve and post {{ $salary->employee?->full_name }}'s salary to accounting?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm" title="Approve & Post"><i class="fas fa-check"></i></button>
                            </form>
                            <form method="POST" action="{{ route('payroll.salary.cancel', $salary) }}" data-confirm="Cancel this draft salary?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm" title="Cancel"><i class="fas fa-times"></i></button>
                            </form>
                            @elseif($salary->status === 'Approved')
                            <form method="POST" action="{{ route('payroll.salary.paid', $salary) }}">
                                @csrf
                                <button class="kade-btn kade-btn-primary kade-btn-sm" title="Mark Paid"><i class="fas fa-check-circle"></i> Paid</button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="fas fa-money-check-alt text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No salaries for {{ $month }}. Click <strong>Run Payroll</strong> to process.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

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
                    <td class="text-right font-semibold" style="color:#800020;">TZS {{ number_format($run->total_net) }}</td>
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
@endsection