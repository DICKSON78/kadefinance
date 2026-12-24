@extends('layouts.app')

@section('title', 'Meeting Ledger - ' . $group->name)

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

@php
    $cf = $group->config;
    $expectedShare = (float) $cf['share_value'];
    $expectedSocial = (float) $cf['social_fund_amount'];
    $expectedFine = (float) $cf['fine_amount'];
@endphp
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-calendar-dots"></i>
        </div>
        <div>
            <h1>Weekly Meeting Ledger</h1>
            <p class="subtitle">{{ $group->name }} ({{ $group->code }}) — record each member's entry for this meeting</p>
        </div>
    </div>
</div>

<form method="POST" action="{{ route('vicoba.meeting.store', $group->id) }}" id="meetingForm">
    @csrf
    <div class="card mb-4">
        <div class="card-body flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">Meeting Date</label>
                <x-form.input type="date" name="meeting_date" value="{{ old('meeting_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required />
            </div>
            <div class="flex-1">
                <label class="kade-label">Notes (optional)</label>
                <x-form.input type="text" name="notes" placeholder="e.g. Attendance 25/28, loan requests reviewed" />
            </div>
            <div class="text-xs text-gray-500" style="padding-bottom:10px;">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="auto_fine_absent" value="1" {{ old('auto_fine_absent') ? 'checked' : '' }}>
                    Auto-fine absent members (TZS {{ number_format($expectedFine) }} each)
                </label>
                Share TZS {{ number_format($expectedShare) }} · Social TZS {{ number_format($expectedSocial) }} · Fine TZS {{ number_format($expectedFine) }}<br>
                A member's loans together may reach shares &times; {{ $cf['max_loan_multiple'] }} (fund now TZS {{ number_format($group->loan_fund) }}, plus what comes in today)
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Member Entries</h3>
            <span class="text-xs text-gray-400">Enter 0 / leave blank for members absent or with nothing</span>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th class="text-center w-20">Shares (#)</th>
                        <th class="text-center w-28">Share TZS</th>
                        <th class="text-center w-28">Social TZS</th>
                        <th class="text-center w-28">Fine TZS</th>
                        <th class="text-center w-28">Loan Repay TZS</th>
                        <th class="text-center w-32">New Loan TZS</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group->members as $m)
                    @php
                        $mb = $m->pivot;
                        $maxLoan = round($mb->share_capital * $cf['max_loan_multiple'], 2);
                        $openLoan = $openLoans->get($mb->id)?->first();
                        $maxLoan = max(0, $maxLoan - (float) $openLoans->get($mb->id, collect())->sum('balance'));
                    @endphp
                    <tr>
                        <td class="font-medium" style="min-width:220px;">
                            {{ $m->full_name }}
                            <span class="block text-xs text-gray-400">{{ $mb->member_no }} · Shares TZS {{ number_format($mb->share_capital, 2) }} · Can still borrow TZS {{ number_format($maxLoan) }}</span>
                            @if ($openLoan)
                            <span class="block text-xs mt-0.5">
                                <span class="text-amber-700">Open loan {{ $openLoan->loan_no }} · Bal TZS {{ number_format($openLoan->balance, 2) }} · Install TZS {{ number_format($openLoan->weekly_installment, 2) }}</span>
                                @if ($openLoan->arrears > 0)
                                <span class="text-red-600 font-semibold"> · Arrears TZS {{ number_format($openLoan->arrears, 2) }}</span>
                                @endif
                            </span>
                            @endif
                        </td>
                        <td class="text-center">
                            <x-form.input type="number" name="items[{{ $mb->id }}][shares]" class="text-center !py-1 share-input" min="0" value="{{ old('items.'.$mb->id.'.shares', 0) }}" data-pid="{{ $mb->id }}" />
                        </td>
                        <td class="text-center">
                            <span class="text-sm font-medium text-gray-700" id="shareAmt-{{ $mb->id }}">0.00</span>
                        </td>
                        <td class="text-center">
                            <x-form.input type="number" name="items[{{ $mb->id }}][social_fund]" class="text-center !py-1" min="0" value="{{ old('items.'.$mb->id.'.social_fund', 0) }}" step="0.01" />
                        </td>
                        <td class="text-center">
                            <x-form.input type="number" name="items[{{ $mb->id }}][fine]" class="text-center !py-1" min="0" value="{{ old('items.'.$mb->id.'.fine', 0) }}" step="0.01" />
                        </td>
                        <td class="text-center">
                            <x-form.input type="number" name="items[{{ $mb->id }}][loan_repayment]" class="text-center !py-1" min="0" value="{{ old('items.'.$mb->id.'.loan_repayment', 0) }}" step="0.01" />
                        </td>
                        <td class="text-center">
                            <x-form.input type="number" name="items[{{ $mb->id }}][loan_disbursed]" class="text-center !py-1" min="0" value="{{ old('items.'.$mb->id.'.loan_disbursed', 0) }}" step="0.01" data-max="{{ $maxLoan }}" />
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-body border-t border-gray-200 flex items-center justify-between">
            <div class="text-sm text-gray-600">
                Expected auto-share for all members: <span class="font-semibold">TZS {{ number_format($expectedShare) }}</span> (default 1 share). Adjust as needed.
            </div>
            <div class="flex gap-3">
                <button type="button" class="kade-btn kade-btn-outline" onclick="prefillShares()"><i class="ph ph-paint-bucket"></i> Default 1 Share Each</button>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Meeting Ledger</button>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script>
    const shareValue = {{ $expectedShare }};
    document.querySelectorAll('.share-input').forEach(inp => {
        inp.addEventListener('input', () => refreshShare(inp));
        refreshShare(inp);
    });
    function refreshShare(inp) {
        const pid = inp.dataset.pid;
        const amt = (parseInt(inp.value) || 0) * shareValue;
        document.getElementById('shareAmt-' + pid).textContent = amt.toLocaleString('en-US', {minimumFractionDigits: 2});
    }
    function prefillShares() {
        document.querySelectorAll('.share-input').forEach(inp => {
            if ((parseInt(inp.value) || 0) === 0) {
                inp.value = 1;
                refreshShare(inp);
            }
        });
    }
</script>
@endpush
@endsection