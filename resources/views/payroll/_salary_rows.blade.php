{{-- The salaries $rows of a month, with what can be done to each. --}}
<div class="overflow-x-auto">
    <table class="kade-table">
        <thead><tr><th>Employee</th><th>Days (P/L)</th><th class="text-right">Gross</th><th class="text-right">Deductions</th><th class="text-right">Net pay</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
            <tbody>
                @forelse($rows as $salary)
                <tr>
                    <td><x-person :of="$salary->employee" :sub="$salary->employee?->designation" /></td>
                    <td class="text-gray-500 text-sm">{{ $salary->present_days }}/{{ $salary->working_days }}
                        @if($salary->lop_days > 0)<span class="text-red-500"> (LOP {{ $salary->lop_days }})</span>@endif
                    </td>
                    <td class="text-right tabular-nums">{{ number_format($salary->gross_pay) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($salary->total_deductions) }}</td>
                    <td class="text-right font-semibold" style="color:#4E5186;">{{ number_format($salary->net_pay) }}</td>
                    <td>
                        @php $m = ['Draft'=>'amber','Approved'=>'blue','Paid'=>'green','Cancelled'=>'gray']; @endphp
                        <span class="badge badge-{{ $m[$salary->status] ?? 'gray' }}">{{ $salary->status }}</span>
                        @if($salary->status === 'Paid')@php [$slipTone, $slip] = match (true) { $salary->slip_seen_at !== null => ['green', 'Payslip seen'], $salary->slip_due_at !== null => ['amber', 'Payslip on its way'], $salary->slip_way === 'Failed' => ['red', 'Payslip did not leave'], $salary->slip_sent_at !== null => ['blue', 'Payslip by '.$salary->slip_way], default => ['gray', $salary->employee?->user?->is_active ? 'Payslip in My Work' : 'Payslip on paper'] }; @endphp<span class="badge badge-{{ $slipTone }}">{{ $slip }}</span>@endif
                    </td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('payroll.payslip', $salary) }}" data-look="pdf" data-look-url="{{ route('payroll.payslip', [$salary, 'view' => 'pdf']) }}" data-look-language="{{ $slipLanguage }}" data-look-name="Payslip, {{ $salary->employee->full_name }}, {{ $salary->payroll_month }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Payslip"><i class="ph ph-file-text"></i></a>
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
                            @if($salary->slip_due_at === null && (filled($salary->employee?->email) || filled($salary->employee?->phone)))<form method="POST" action="{{ route('payroll.slips.send') }}">@csrf<input type="hidden" name="month" value="{{ $salary->payroll_month }}"><input type="hidden" name="salary_id" value="{{ $salary->id }}"><button class="kade-btn kade-btn-outline kade-btn-sm" title="Send the payslip" aria-label="Send the payslip to {{ $salary->employee->full_name }}"><i class="ph ph-paper-plane-tilt"></i></button></form>@endif
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" title="Take the payment back" aria-label="Take back the payment to {{ $salary->employee?->full_name }}" onclick="askReason('unpaySalary', @js(route('payroll.salary.unpay', $salary)), @js($salary->employee?->full_name.', TZS '.number_format($salary->net_pay)))"><i class="ph ph-arrow-counter-clockwise"></i></button>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7"><x-empty icon="ph-money" :title="$empty[0]" :subtitle="$empty[1]" /></td></tr>
                @endforelse
            </tbody>
    </table>
</div>
