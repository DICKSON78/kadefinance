@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $in = $transaction->type === 'Deposit';
    $client = $account->client;
@endphp
<x-pdf.page :title="$in ? 'Deposit receipt' : 'Withdrawal receipt'" :number="$transaction->reference" :badge="$transaction->reversed_at ? 'Reversed' : null" :institution="$account->institution" :stamp="$transaction->reversed_at ? null : \App\Services\Stamp::onPaper($account->institution)" :meta="['Account' => $account->account_no, 'Date' => $transaction->created_at->format('d M Y, H:i')]">
<table class="two"><tr>
    <td><div class="lb">{{ $in ? 'Received from' : 'Paid to' }}</div><div class="big">{{ $account->ownerName() }}</div>{{ $client?->client_no }}</td>
    <td><div class="lb">Paid by</div>{{ str_replace('_', ' ', $transaction->payment_method ?? 'Cash') }}@if($transaction->payer_reference)<br>Reference {{ $transaction->payer_reference }}@endif @if($transaction->signed_by)<br>Signed by {{ implode(', ', $transaction->signed_by) }}@endif</td>
</tr></table>
<table class="itm" style="margin-top:5mm"><thead><tr><th>What it was</th><th class="r">Amount (TZS)</th></tr></thead><tbody>
    <tr><td>Balance before</td><td class="r">{{ $n($transaction->balance_before) }}</td></tr>
    <tr><td>{{ $in ? 'Paid in' : 'Taken out' }}{{ $transaction->description ? ', '.$transaction->description : '' }}</td><td class="r">{{ $n($transaction->amount) }}</td></tr>
    @foreach($transaction->charges as $charge)<tr><td>{{ $charge->charge?->name ?? 'Fee' }}{{ $charge->status === 'Returned' ? ', given back' : '' }}</td><td class="r">{{ $n($charge->amount) }}</td></tr>@endforeach
</tbody></table>
<table class="cols"><tr>
    <td class="cl"><h3>Left on the account</h3><div class="big">TZS {{ $n((float) $transaction->balance_after - ($transaction->reversed_at ? 0 : (float) $transaction->charges->where('status', 'Collected')->sum('amount'))) }}</div>After this movement</td><td class="cg"></td>
    <td class="cr"><table class="led"><tr class="tot"><td>{{ $in ? 'RECEIVED' : 'PAID OUT' }} (TZS)</td><td class="am"><div>{{ $n($transaction->amount) }}</div></td></tr></table></td>
</tr></table>
@if($transaction->reversed_at)<div class="note">Reversed on {{ $transaction->reversed_at->format('d M Y') }}: {{ $transaction->reversal_reason }}</div>@endif
<x-pdf.signs :people="$in ? [['Received by', $transaction->createdBy?->name ?? '']] : [['Received the money', $account->ownerName()], ['Paid by', $transaction->createdBy?->name ?? '']]" />
</x-pdf.page>
