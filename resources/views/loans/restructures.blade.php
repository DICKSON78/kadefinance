@extends('layouts.app')
@section('title', 'Loan Restructuring - ' . $loan->loan_no)
@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-arrows-clockwise"></i></div>
        <div>
            <h1>Loan Restructuring</h1>
            <p class="subtitle">{{ $loan->loan_no }} — {{ $loan->client?->full_name }}</p>
        </div>
    </div>
    <a href="{{ route('loans.show', $loan) }}" class="kade-btn kade-btn-outline">
        <i class="ph ph-arrow-left"></i> Back to Loan
    </a>
</div>
@php
    $pendingCount = $loan->schedules()->whereIn('status', ['Pending','Partially_Paid'])->count();
    $outstanding = $loan->outstandingPrincipal;
    $bestCase = $pendingCount > 0 ? round($loan->outstandingBalance / $pendingCount, 0) : 0;
@endphp
<div class="max-w-3xl mx-auto">
    @if(! in_array($loan->status, ['Disbursed','Active']))
        <div class="card mb-6" style="border-left:4px solid #8387B7;">
            <div class="card-body p-5">
                <p class="text-sm text-gray-700">
                    <i class="ph ph-info mr-2" style="color:#8387B7;"></i>
                    Restructuring is only available for loans in <strong>Disbursed</strong> or <strong>Active</strong> status.
                </p>
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-header flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                    <i class="ph ph-arrows-clockwise text-sm" style="color:#4E5186;"></i> Restructure Loan
                </h3>
                <span class="badge badge-{{ $loan->is_restructured ? 'gold' : 'gray' }}">
                    {{ $loan->is_restructured ? 'Previously restructured (' . $loan->restructure_count . 'x)' : 'Not restructured' }}
                </span>
            </div>
            <div class="card-body">
                <div class="divide-y divide-slate-100">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 py-4">
                        <div>
                            <label class="kade-label">Outstanding principal</label>
                            <p class="text-xl font-bold" style="color:#4E5186;">TZS {{ number_format($outstanding) }}</p>
                        </div>
                        <div>
                            <label class="kade-label">Current installment</label>
                            <p class="text-sm text-gray-700 mt-2">≈ TZS {{ number_format($bestCase) }}</p>
                        </div>
                        <div>
                            <label class="kade-label">Remaining installments</label>
                            <p class="text-sm text-gray-700 mt-2">{{ $pendingCount }}</p>
                        </div>
                    </div>

                    <form action="{{ route('loans.restructure.store', $loan) }}" method="POST" class="py-4">
                        @csrf
                        <div class="mt-4 p-4 rounded-lg" style="background:#F3F8F7; border:1px solid #B5D0CD;">
                            <p class="text-sm font-semibold" style="color:#4E5186;">
                                <i class="ph ph-shield-check mr-1"></i> BOT rule: a restructured loan stays classified <strong>Substandard</strong> until 4 consecutive installments are paid.
                            </p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                            <div>
                                <label class="kade-label" for="res_type">Restructure type <span class="text-red-600">*</span></label>
                                <x-form.select name="type" id="res_type" required>
                                    <option value="tenure_extension">Tenure extension</option>
                                    <option value="rate_revision">Interest rate revision</option>
                                    <option value="principal_reduction">Principal reduction</option>
                                    <option value="repayment_holiday">Repayment holiday</option>
                                </x-form.select>
                            </div>
                            <div>
                                <label class="kade-label" for="res_reason">Reason <span class="text-red-600">*</span></label>
                                <x-form.input type="text" name="reason" id="res_reason" placeholder="e.g. Client cashflow disruption" required/>
                            </div>
                            <div>
                                <label class="kade-label" for="res_tenor">New tenor from today ({{ $loan->tenor_unit ?? 'months' }}) <span class="text-red-600">*</span></label>
                                <x-form.input type="number" name="new_tenor" id="res_tenor" value="{{ $loan->tenor }}" min="1" required/>
                            </div>
                            <div>
                                <label class="kade-label" for="res_rate">New interest rate (% {{ \App\Models\LoanProduct::RATE_PERIODS[$loan->rate_frequency] ?? 'per month' }}) <span class="text-red-600">*</span></label>
                                <x-form.input type="number" step="0.01" name="new_interest_rate" id="res_rate" value="{{ $loan->interest_rate }}" min="0" max="100" required/>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="kade-label" for="res_holiday">Holiday installments (repayment holiday only)</label>
                                <x-form.input type="number" name="holiday_installments" id="res_holiday" min="1" placeholder="Installments with nothing to pay; their interest is collected after the holiday"/>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="kade-label" for="res_arrears">Principal forgiven (TZS)</label>
                                <x-form.input type="number" step="0.01" name="arrears_forgiven" id="res_arrears" value="0" min="0" placeholder="Optional principal forgiveness"/>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="kade-label" for="res_fee">Fee for the new terms (TZS)</label>
                                <x-form.input type="number" step="0.01" name="fee" id="res_fee" min="0" placeholder="Paid with the first new installment"/>
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-3 mt-5">
                            <a href="{{ route('loans.show', $loan) }}" class="kade-btn kade-btn-outline">Cancel</a>
                            <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Approve this restructure and regenerate the repayment schedule?">
                                <i class="ph ph-check"></i> Approve Restructure
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if($loan->restructures()->count() > 0)
        <div class="card mt-6">
            <div class="card-header">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                    <i class="ph ph-clock-counter-clockwise text-sm" style="color:#4E5186;"></i> Restructuring History
                </h3>
            </div>
            <div class="card-body">
                <div class="overflow-x-auto">
                    <table class="kade-table">
                        <thead>
                            <tr>
                                <th>Date</th><th>Type</th><th>Tenor</th><th>Rate</th><th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($loan->restructures()->latest()->get() as $rs)
                                <tr>
                                    <td class="text-sm">{{ $rs->approved_at?->format('d M Y') }}</td>
                                    <td class="text-sm">{{ str_replace('_',' ',$rs->type) }}</td>
                                    <td class="text-sm">{{ $rs->old_tenor }} → {{ $rs->new_tenor }}</td>
                                    <td class="text-sm">{{ $rs->old_interest_rate }}% → {{ $rs->new_interest_rate }}%</td>
                                    <td class="text-sm">{{ $rs->reason }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection