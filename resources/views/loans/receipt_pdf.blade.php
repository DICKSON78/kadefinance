@php $n = fn ($amount) => number_format((float) $amount, 2); $loan = $payment->loan; @endphp
<x-pdf.page title="Payment receipt" :number="$payment->payment_no" :badge="$payment->reversed_at ? 'Reversed' : null" :institution="$loan->institution" :stamp="$payment->reversed_at ? null : \App\Services\Stamp::onPaper($loan->institution)" :meta="['Loan' => $loan->loan_no, 'Paid on' => $payment->payment_date?->format('d M Y')]">
<table class="two"><tr>
    <td><div class="lb">Received from</div><div class="big">{{ $loan->client?->full_name }}</div>{{ $loan->client?->client_no }}</td>
    <td><div class="lb">Paid by</div>{{ str_replace('_', ' ', $payment->payment_method) }}@if($payment->reference)<br>Reference {{ $payment->reference }}@endif</td>
</tr></table>
<table class="itm" style="margin-top:5mm"><thead><tr><th>What it paid</th><th class="r">Amount (TZS)</th></tr></thead><tbody>
@foreach(array_filter(['Principal' => $payment->principal, 'Interest' => $payment->interest, 'Fees' => $payment->fees, 'Late charges' => $payment->penalty, 'Held for you' => round($payment->amount - $payment->principal - $payment->interest - $payment->fees - $payment->penalty, 2)], fn ($amount) => (float) $amount > 0) as $label => $amount)<tr><td>{{ $label }}</td><td class="r">{{ $n($amount) }}</td></tr>@endforeach
</tbody></table>
<table class="cols"><tr>
    <td class="cl"><h3>Left on the loan</h3><div class="big">TZS {{ $n($left) }}</div>@if($loan->isForeign())<b>{{ $loan->say($left) }}</b> at today's rate<br>@endif Principal, interest and fees still to pay, as on {{ now()->format('d M Y') }}@if($next)<p class="quiet">Next payment: TZS {{ $n($next->balance) }} on {{ $next->due_date?->format('d M Y') }}</p>@endif</td><td class="cg"></td>
    <td class="cr"><table class="led"><tr class="tot"><td>RECEIVED (TZS)</td><td class="am"><div>{{ $n($payment->amount) }}</div></td></tr>@if($payment->fx_rate)<tr><td>In {{ $loan->currency }}, at {{ number_format((float) $payment->fx_rate, 2) }}</td><td class="am">{{ $loan->say($payment->amount, (float) $payment->fx_rate) }}</td></tr>@endif</table></td>
</tr></table>
@if($payment->reversed_at)<p>Reversed on {{ $payment->reversed_at->format('d M Y') }}: {{ $payment->reversal_reason }}</p>@endif
<p class="quiet">Recorded by {{ $payment->createdBy?->name ?? 'the system' }} on {{ $payment->created_at->format('d M Y H:i') }}.</p>
</x-pdf.page>
