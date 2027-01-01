@php $isVat = $row->tax === \App\Models\WithheldTax::VAT; $n = fn ($amount) => number_format((float) $amount, 2); @endphp
<x-pdf.page :title="$isVat ? 'Certificate of VAT withheld' : 'Withholding tax certificate'" :number="$row->number()" :institution="$institution" :stamp="$institution ? \App\Services\Stamp::onPaper($institution) : null" :meta="['Date' => $row->withheld_on->format('d M Y'), 'Our TIN' => $institution?->tin_no]">
<table class="two"><tr>
    <td><div class="lb">Tax was withheld from</div><div class="big">{{ $row->payee }}</div>TIN {{ $row->tin ?? 'not given' }}@if($row->vendor?->vrn)<br>VRN {{ $row->vendor->vrn }}@endif @if($row->vendor?->address)<br>{{ $row->vendor->address }}@endif</td>
    <td><div class="lb">Withheld by</div><div class="big">{{ $institution?->name }}</div>TIN {{ $institution?->tin_no ?? 'not given' }}@if($institution?->address)<br>{{ $institution->address }}@endif</td>
</tr></table>
<table class="itm" style="margin-top:5mm"><thead><tr><th>Payment for</th><th>Kind</th><th class="r">Amount without VAT (TZS)</th><th class="r">Rate</th><th class="r">Tax withheld (TZS)</th></tr></thead><tbody>
<tr><td>{{ $row->what_for }}</td><td>{{ \App\Services\Taxes::kindName($row) }}</td><td class="r">{{ $n($row->base) }}</td><td class="r">{{ $row->rate }}%</td><td class="r">{{ $n($row->amount) }}</td></tr>
</tbody></table>
<table class="cols"><tr>
    <td class="cl"><h3>Handed to TRA</h3>@if($row->payment)On {{ $row->payment->paid_on->format('d M Y') }}@if($row->payment->reference)<br>Reference {{ $row->payment->reference }}@endif @else Due by {{ \App\Services\TaxDesk::dueOn($row->tax, $row->withheld_on->format('Y-m'))->format('d M Y') }}@endif</td><td class="cg"></td>
    <td class="cr"><table class="led"><tr class="tot"><td>WITHHELD (TZS)</td><td class="am"><div>{{ $n($row->amount) }}</div></td></tr></table></td>
</tr></table>
<x-pdf.signs :people="[['For '.($institution?->name ?? 'the institution'), 'Name, signature and date']]" />
</x-pdf.page>
