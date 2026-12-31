@php
    $rows = $loan->schedules; $n = fn ($amount) => number_format((float) $amount, 2);
    $next = $rows->firstWhere('balance', '>', 0);
    $extra = array_filter(['Fees' => 'fees', 'Penalty' => 'penalty'], fn (string $key) => $rows->sum($key) > 0);
    $state = fn ($row) => $row->total <= 0 ? 'Moved' : ($row->balance <= 0 ? 'Paid' : ($row->due_date?->lt(today()) ? 'Late' : ($row->is($next) ? 'Next' : 'To pay')));
@endphp
<x-pdf.page title="Repayment schedule" :number="$loan->loan_no" :badge="str_replace('_', ' ', $loan->status)" :institution="$loan->institution" :stamp="$loan->isGranted() ? \App\Services\Stamp::onPaper($loan->institution) : null" :meta="['Product' => $loan->product?->name, 'Interest' => $loan->rate_description, 'Paid out' => $loan->disbursement_date?->format('d M Y') ?? 'Not yet', 'Last payment due' => $rows->max('due_date')?->format('d M Y')]">
<table class="two"><tr>
    <td><div class="lb">For</div><div class="big">{{ $loan->client?->full_name }}</div>{{ $loan->client?->client_no }}</td>
    <td><div class="lb">Contact</div>{{ $loan->client?->phone ?: '—' }}</td>
</tr></table>
<table class="itm" style="margin-top:5mm"><thead><tr><th>No.</th><th>Due date</th><th class="r">Principal</th><th class="r">Interest</th>@foreach($extra as $label => $key)<th class="r">{{ $label }}</th>@endforeach<th class="r">Amount</th><th class="r">Paid</th><th class="r">Balance</th><th>Status</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row->installment_no }}</td><td style="white-space:nowrap">{{ $row->due_date?->format('d M Y') ?? 'Set at payout' }}</td><td class="r">{{ $n($row->principal) }}</td><td class="r">{{ $n($row->interest) }}</td>@foreach($extra as $key)<td class="r">{{ $n($row->{$key}) }}</td>@endforeach<td class="r">{{ $n($row->total) }}</td><td class="r">{{ $n($row->paid_total) }}</td><td class="r">{{ $n($row->balance) }}</td><td>{{ $state($row) }}</td></tr>@endforeach
</tbody></table>
<table class="cols"><tr>
    <td class="cl"><h3>Next payment</h3>@if($next?->due_date)<div class="big">TZS {{ $n($next->balance) }}</div>Due on {{ $next->due_date->format('d M Y') }}@elseif($next)Set at payout @else Paid in full @endif<p class="quiet">{{ $rows->where('status', 'Paid')->count() }} of {{ $rows->count() }} installments paid</p></td><td class="cg"></td>
    <td class="cr"><table class="led">@foreach(array_filter(['Principal' => $rows->sum('principal'), 'Interest' => $rows->sum('interest'), 'Fees' => $rows->sum('fees'), 'Penalties' => $rows->sum('penalty')]) as $label => $amount)<tr><td>{{ $label }}</td><td class="am">{{ $n($amount) }}</td></tr>@endforeach
        <tr><td>Paid so far</td><td class="am">{{ $n($rows->sum('paid_total')) }}</td></tr><tr class="tot"><td>BALANCE DUE (TZS)</td><td class="am"><div>{{ $n($rows->sum('balance')) }}</div></td></tr>@if($loan->isForeign())<tr><td>In {{ $loan->currency }}, at {{ number_format((float) $loan->fx_rate, 2) }}</td><td class="am">{{ $loan->say($rows->sum('balance')) }}</td></tr>@endif</table></td>
</tr></table>
</x-pdf.page>
