@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $in = $transactions->filter(fn ($one) => $one->isCredit());
    $out = $transactions->reject(fn ($one) => $one->isCredit());
@endphp
<x-pdf.page title="Savings statement" :number="$account->account_no" :institution="$account->institution" :stamp="\App\Services\Stamp::onPaper($account->institution)" :meta="['From' => $period->start->format('d M Y'), 'To' => $period->end->format('d M Y')]">
<table class="two"><tr>
    <td><div class="lb">Account of</div><div class="big">{{ $account->ownerName() }}</div>{{ $account->client?->client_no }}</td>
    <td><div class="lb">Product</div>{{ $account->product?->name }}<br>{{ (float) $account->product?->interest_rate }}% a year<br>Fees in this time: TZS {{ $n($transactions->where('type', 'Charge')->sum('amount') - $transactions->where('type', 'Charge_Return')->sum('amount')) }}</td>
</tr></table>
<table class="kpi" style="margin:5mm 0"><tr>
    <td><span>At the start</span><b>{{ $n($opening) }}</b></td><td><span>Money in</span><b>{{ $n($in->sum('amount')) }}</b><p>{{ $in->count() }} movements</p></td>
    <td><span>Money out</span><b>{{ $n($out->sum('amount')) }}</b><p>{{ $out->count() }} movements</p></td><td><span>At the end</span><b>{{ $n($transactions->last()?->balance_after ?? $opening) }}</b></td>
</tr></table>
<table class="itm"><thead><tr><th>Date</th><th>Movement</th><th>Reference</th><th class="r">In</th><th class="r">Out</th><th class="r">Balance</th></tr></thead><tbody>
    <tr class="sub"><td colspan="5">Balance at the start</td><td class="r">{{ $n($opening) }}</td></tr>
    @foreach($transactions as $one)<tr><td>{{ $one->created_at->format('d M Y') }}</td><td>{{ $one->name() }}{{ $one->reversed_at ? ' (reversed)' : '' }}</td><td>{{ $one->payer_reference ?: $one->reference }}</td><td class="r">{{ $one->isCredit() ? $n($one->amount) : '' }}</td><td class="r">{{ $one->isCredit() ? '' : $n($one->amount) }}</td><td class="r">{{ $n($one->balance_after) }}</td></tr>@endforeach
</tbody></table>
<p class="quiet">Amounts in Tanzanian shillings. Tell us within 30 days if something here is not right.</p>
</x-pdf.page>
