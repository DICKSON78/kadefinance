{{-- The repayment schedule as a statement: from, to, the installments, and what is left to pay. --}}
@php
    $rows = $loan->schedules;
    $from = $loan->institution;
    $next = $rows->firstWhere('balance', '>', 0);
    $hasFees = $rows->sum('fees') > 0;
    $hasPenalty = $rows->sum('penalty') > 0;
    $paid = $rows->where('status', 'Paid')->count();
    $late = fn ($row) => $row->balance > 0 && $row->due_date?->lt(today());
@endphp
<article class="invoice">
    <header class="invoice-head">
        <div class="flex items-start gap-3">
            <img src="/images/mark.svg" alt="" width="44" height="44">
            <div class="text-sm text-gray-600">
                <p class="text-base font-semibold text-gray-900">{{ $from?->name }}</p>
                @if($from?->address)<p>{{ $from->address }}</p>@endif
                <p>{{ implode(', ', array_filter([$from?->phone, $from?->email])) }}</p>
            </div>
        </div>
        <div class="sm:text-right">
            <h2 class="invoice-title">Repayment schedule</h2>
            <p class="text-sm text-gray-600 mt-1">No. {{ $loan->loan_no }}</p>
            <button type="button" onclick="window.print()" class="kade-btn kade-btn-primary kade-btn-sm mt-3 no-print"><i class="ph ph-printer"></i> Print</button>
        </div>
    </header>

    <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 pb-6">
        <div class="text-sm">
            <p class="text-gray-500 mb-1">For</p>
            <p class="text-base font-semibold">{{ $loan->client?->full_name }}</p>
            <p class="text-gray-600">{{ $loan->client?->client_no }}</p>
            <p class="text-gray-600">{{ $loan->client?->phone }}</p>
        </div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 sm:justify-self-end">
            <dt>Product</dt><dd>{{ $loan->product?->name }}</dd>
            <dt>Interest</dt><dd>{{ $loan->rate_description }}</dd>
            <dt>Paid out</dt><dd>{{ $loan->disbursement_date?->format('d M Y') ?? 'Not yet' }}</dd>
            <dt>Last payment due</dt><dd>{{ $rows->max('due_date')?->format('d M Y') ?? 'Set at payout' }}</dd>
        </dl>
    </div>

    <div class="overflow-x-auto">
        <table class="invoice-lines">
            <thead>
                <tr>
                    <th>No.</th><th>Due date</th><th class="num">Principal</th><th class="num">Interest</th>
                    @if($hasFees)<th class="num">Fees</th>@endif
                    @if($hasPenalty)<th class="num">Penalty</th>@endif
                    <th class="num">Amount</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr class="{{ $row->balance <= 0 ? 'is-paid' : ($row->is($next) ? 'is-next' : '') }}">
                        <td>{{ $row->installment_no }}</td>
                        <td>{{ $row->due_date?->format('d M Y') ?? 'Set at payout' }}</td>
                        <td class="num">{{ number_format($row->principal) }}</td>
                        <td class="num">{{ number_format($row->interest) }}</td>
                        @if($hasFees)<td class="num">{{ number_format($row->fees) }}</td>@endif
                        @if($hasPenalty)<td class="num">{{ number_format($row->penalty) }}</td>@endif
                        <td class="num font-medium">{{ number_format($row->total) }}</td>
                        <td class="num">{{ number_format($row->paid_total) }}</td>
                        <td class="num font-semibold">{{ number_format($row->balance) }}</td>
                        <td>
                            @if($late($row))
                                <span class="badge badge-red">Late</span>
                            @else
                                <span class="badge badge-{{ ['Pending' => 'amber', 'Partially_Paid' => 'blue', 'Paid' => 'green'][$row->status] ?? 'gray' }}">{{ $row->total <= 0 ? 'Moved' : ($row->is($next) && $row->status === 'Pending' ? 'Next' : str_replace('_', ' ', $row->status)) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <footer class="grid sm:grid-cols-2 gap-8 p-5 sm:p-7">
        <div class="text-sm">
            @if($next?->due_date)
                <p class="text-gray-500">Next payment</p>
                <p class="text-lg font-semibold">TZS {{ number_format($next->balance) }}</p>
                <p class="text-gray-600">Due on {{ $next->due_date->format('d M Y') }}</p>
            @elseif(! $next)
                <p class="text-lg font-semibold">Paid in full</p>
            @endif
            <div class="progress mt-4 max-w-xs"><div class="progress-fill brand" style="width:{{ round($paid / $rows->count() * 100) }}%"></div></div>
            <p class="text-gray-600 mt-2">{{ $paid }} of {{ $rows->count() }} installments paid</p>
        </div>
        <dl class="w-full max-w-sm sm:justify-self-end space-y-2">
            @foreach(array_filter(['Principal' => $rows->sum('principal'), 'Interest' => $rows->sum('interest'), 'Fees' => $rows->sum('fees'), 'Penalties' => $rows->sum('penalty')]) as $label => $amount)
                <div class="flex justify-between gap-4"><dt>{{ $label }}</dt><dd class="tabular-nums">{{ number_format($amount) }}</dd></div>
            @endforeach
            <div class="flex justify-between gap-4 border-t border-[#E3E6F0] pt-2"><dt>Total</dt><dd class="tabular-nums">{{ number_format($rows->sum('total')) }}</dd></div>
            <div class="flex justify-between gap-4"><dt>Paid so far</dt><dd class="tabular-nums">{{ number_format($rows->sum('paid_total')) }}</dd></div>
            <div class="invoice-due"><span>Balance due</span><span class="tabular-nums">TZS {{ number_format($rows->sum('balance')) }}</span></div>
        </dl>
    </footer>
</article>
