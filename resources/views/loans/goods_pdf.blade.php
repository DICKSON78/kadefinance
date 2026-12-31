<x-pdf.page title="Delivery note" :number="$loan->loan_no" :institution="$institution" :meta="['Seller' => $loan->vendor?->name, 'Borrower' => $loan->client?->full_name, 'Date' => today()->format('d M Y')]">
<h3 style="margin-top:0">Goods</h3>
<table class="itm"><thead><tr><th style="width:6%">#</th><th>Item</th><th>Serial number</th><th class="r">Number</th><th class="r">Price each (TZS)</th><th class="r">Total (TZS)</th></tr></thead><tbody>
@foreach($loan->goods as $good)<tr><td>{{ $loop->iteration }}</td><td>{{ $good->description }}</td><td>{{ $good->serial_no ?: '' }}</td><td class="r">{{ $good->quantity }}</td><td class="r">{{ number_format($good->unit_price, 2) }}</td><td class="r">{{ number_format($good->total(), 2) }}</td></tr>@endforeach
<tr class="sub"><td colspan="5">TOTAL</td><td class="r">{{ number_format($worth, 2) }}</td></tr></tbody></table>
<h3>Who pays the seller</h3>
<table class="itm"><tr><th style="width:50%">{{ $institution?->name }}, on loan {{ $loan->loan_no }}</th><td class="r">TZS {{ number_format($worth - $byBorrower, 2) }}</td></tr><tr><th>{{ $loan->client?->full_name }}</th><td class="r">TZS {{ number_format($byBorrower, 2) }}</td></tr></table>
<h3>Received</h3>
<p class="txt">I, {{ $loan->client?->full_name }}, received the goods above in good order from {{ $loan->vendor?->name }}. I looked at them before I signed. The loan is repaid as agreed whether or not I keep the goods.</p>
<x-pdf.signs :people="[['Borrower signature and date', $loan->client?->full_name], ['Seller signature, stamp and date', $loan->vendor?->name], ['For the lender', 'Name, signature and date', true]]" :stamp="$stamp" />
</x-pdf.page>
