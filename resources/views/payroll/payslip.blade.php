@extends('layouts.app')

@section('title', 'Payslip - ' . $salary->employee->full_name . ' - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-file-text"></i></div>
        <div>
            <h1>Payslip</h1>
            <p class="subtitle">{{ $salary->payroll_month }} · {{ $salary->employee->full_name }}</p>
        </div>
    </div>
    <div class="page-header-right">
        <a href="{{ $backUrl ?? route('payroll.index', ['month' => $salary->payroll_month]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
        <button onclick="window.print()" class="kade-btn kade-btn-primary"><i class="ph ph-printer"></i> Print</button>
    </div>
</div>

<div class="max-w-2xl mx-auto">
    <div class="card payslip print-area">
        <div style="background:#4E5186; color:#fff; padding:1.5rem; border-radius:0.75rem 0.75rem 0 0;">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-white/20 grid place-items-center"><i class="ph ph-bank"></i></div>
                    <div>
                        <p class="font-bold text-lg leading-tight">{{ \App\Support\Tenant::institution()?->name ?? 'FedhaDesk' }}</p>
                        <p class="text-xs text-white/70">Employee Salary Slip</p>
                    </div>
                </div>
                <div class="text-right">
                    <p class="font-mono text-xs text-white/70">{{ $salary->run?->run_no ?? '—' }}</p>
                    <p class="font-bold">{{ $salary->payroll_month }}</p>
                </div>
            </div>
        </div>

        <div class="p-6">
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6 text-sm">
                <div>
                    <p class="text-gray-400 text-xs uppercase">Employee</p>
                    <p class="font-semibold text-gray-900">{{ $salary->employee->full_name }}</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase">Emp No</p>
                    <p class="text-gray-700">{{ $salary->employee->emp_no }}</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase">Designation</p>
                    <p class="text-gray-700">{{ $salary->employee->designation ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase">Department</p>
                    <p class="text-gray-700">{{ $salary->employee->department ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase">Bank</p>
                    <p class="text-gray-700">{{ $salary->employee->bank_name ?? '—' }} {{ $salary->employee->bank_account_no }}</p>
                </div>
                <div>
                    <p class="text-gray-400 text-xs uppercase">Days worked / not paid</p>
                    <p class="text-gray-700">{{ $salary->present_days }} / {{ $salary->lop_days }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h4 class="font-semibold text-sm mb-2 flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-green-500"></span> Earnings</h4>
                    <table class="w-full text-sm">
                        <tbody>
                            @foreach($salary->breakdowns->where('type', 'Earning') as $b)
                            <tr>
                                <td class="py-1 text-gray-700">{{ $b->payhead_name }}</td>
                                <td class="py-1 text-right font-semibold">TZS {{ number_format($b->amount, 2) }}</td>
                            </tr>
                            @endforeach
                            <tr class="border-t border-gray-200">
                                <td class="py-2 text-gray-900 font-bold">Gross Pay</td>
                                <td class="py-2 text-right font-bold" style="color:#4E5186;">TZS {{ number_format($salary->gross_pay, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h4 class="font-semibold text-sm mb-2 flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-red-400"></span> Deductions</h4>
                    <table class="w-full text-sm">
                        <tbody>
                            @forelse($salary->breakdowns->where('type', 'Deduction') as $b)
                            <tr>
                                <td class="py-1 text-gray-700">{{ $b->payhead_name }}</td>
                                <td class="py-1 text-right">(TZS {{ number_format($b->amount, 2) }})</td>
                            </tr>
                            @empty
                            <tr><td class="py-1 text-gray-400">— No deductions —</td></tr>
                            @endforelse
                            <tr class="border-t border-gray-200">
                                <td class="py-2 text-gray-900 font-bold">Total Deductions</td>
                                <td class="py-2 text-right font-semibold">(TZS {{ number_format($salary->total_deductions, 2) }})</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            @php $statutory = $salary->breakdowns->where('type', 'Statutory'); @endphp
            @if($statutory->count())
            <div class="mt-4">
                <h4 class="font-semibold text-sm mb-2 text-gray-500 flex items-center gap-2"><i class="ph ph-buildings"></i> Employer Statutory (not deducted from pay)</h4>
                <table class="w-full text-sm">
                    <tbody>
                        @foreach($statutory as $b)
                        <tr>
                            <td class="py-1 text-gray-600">{{ $b->payhead_name }}</td>
                            <td class="py-1 text-right text-gray-600">TZS {{ number_format($b->amount, 2) }}</td>
                        </tr>
                        @endforeach
                        <tr class="border-t border-gray-200">
                            <td class="py-1 text-gray-600 font-semibold">Total Employer Statutory</td>
                            <td class="py-1 text-right font-semibold" style="color:#4E5186;">TZS {{ number_format($statutory->sum('amount'), 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            @endif

            <div class="mt-6 flex items-center justify-between px-4 py-3 rounded-lg" style="background:#F4F5FB;">
                <span class="font-bold text-gray-900 text-lg">Net Pay</span>
                <span class="font-extrabold text-xl" style="color:#4E5186;">TZS {{ number_format($salary->net_pay, 2) }}</span>
            </div>

            <p class="mt-4 text-xs text-gray-400 text-center">
                Status: <span class="badge badge-{{ $salary->status === 'Paid' ? 'green' : 'blue' }}">{{ $salary->status }}</span>
                @if($salary->payment_date) · Paid on {{ $salary->payment_date->format('d M Y') }} ({{ $salary->payment_mode }}) @endif
                @if($salary->journal_id) · JE #{{ $salary->journal_id }} @endif
            </p>
        </div>
    </div>
</div>

<style>
@media print {
    body { background: #fff; }
    .sidebar, .topbar, .page-header, .no-print { display: none !important; }
    .main-content { margin: 0 !important; padding: 0 !important; max-width: 100% !important; }
    .payslip { box-shadow: none !important; border: 1px solid #e5e7eb; }
    button { display: none !important; }
}
</style>
@endsection