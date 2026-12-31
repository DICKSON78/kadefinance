@php $n = fn ($amount) => number_format((float) $amount, 2); @endphp
<x-pdf.page title="Passbook" size="A5" :number="$account->account_no" :institution="$account->institution" :meta="['From' => $period->start->format('d M Y'), 'To' => $period->end->format('d M Y')]">
<table class="two"><tr><td><div class="lb">Account of</div><div class="big">{{ $account->ownerName() }}</div>{{ $account->client?->client_no }}</td><td><div class="lb">Product</div>{{ $account->product?->name }}@if($account->branch)<br>{{ $account->branch->name }}@endif</td></tr></table>
<table class="itm tight" style="margin-top:4mm"><thead><tr><th>Date</th><th>Movement</th><th class="r">In</th><th class="r">Out</th><th class="r">Balance</th><th>Sign</th></tr></thead><tbody>
    <tr class="sub"><td colspan="4">Brought forward</td><td class="r">{{ $n($opening) }}</td><td></td></tr>
    @foreach($rows as $one)<tr><td>{{ $one->created_at->format('d/m/y') }}</td><td>{{ $one->name() }}{{ $one->reversed_at ? ' (reversed)' : '' }}</td><td class="r">{{ $one->isCredit() ? $n($one->amount) : '' }}</td><td class="r">{{ $one->isCredit() ? '' : $n($one->amount) }}</td><td class="r">{{ $n($one->balance_after) }}</td><td></td></tr>@endforeach
    @for($i = $rows->count(); $i < 12; $i++)<tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td></tr>@endfor
</tbody></table>
</x-pdf.page>
