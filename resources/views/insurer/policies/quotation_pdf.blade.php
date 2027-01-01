@php
    use App\Models\Insurance\Product; use App\Services\Insurance\Rating; use App\Support\Money;
    $product = $policy->product; $customer = $policy->customer; $items = $policy->items->whereNull('removed_on');
    $names = Product::ITEMS[$product->class] ?? ['Item', 'Number or address'];
    $list = fn (?string $text): array => array_filter(array_map('trim', explode("\n", (string) $text)));
    $state = ['Referred' => 'Waiting for approval', 'Declined' => 'Declined'][$policy->status] ?? null;
@endphp
<x-pdf.page title="Quotation" :number="$policy->quote_no" :badge="$state" :institution="$institution" :meta="['Date' => $policy->created_at->format('d M Y'), 'Cover from' => $policy->starts_on->format('d M Y'), 'Cover to' => $policy->ends_on->format('d M Y')]">
<x-slot:style>.qt td{padding:1mm 0;font-size:8.6pt}.qt td.a{text-align:right;white-space:nowrap}.qt tr.t td{border-top:.38mm solid #000;font-weight:700;font-size:10.5pt;padding-top:2mm}.itm,.itm th,.itm td{border-left:0;border-right:0}.itm td{border-color:#ccc}.itm tr.sub td{border-top:.3mm solid #000;border-bottom:.38mm solid #000;background:none}.itm th{border-bottom:.3mm solid #000;text-transform:none;letter-spacing:0}.acc{width:100%;margin-top:7mm;border:.3mm solid #000;page-break-inside:avoid}.acc td{padding:3mm 4mm;vertical-align:top;font-size:8.2pt;width:50%}.dots{border-bottom:.25mm dotted #000;height:9mm}</x-slot:style>
<table class="two"><tr><td><div class="lb">Prepared for</div><div class="big">{{ $customer->name }}</div><p class="txt">{!! implode('<br>', array_map(e(...), array_filter([$customer->customer_no, $customer->phone, $customer->location]))) !!}</p></td>
<td><div class="lb">Insurance asked for</div><div class="big">{{ $product->name }}</div><p class="txt">{{ $product->class }}<br>Sold by {{ $policy->intermediary?->name ?? 'the company' }}</p></td></tr></table>
<p class="txt" style="margin-top:6mm">Dear {{ $customer->name }},<br>Thank you for asking us. We offer the insurance below at the price and on the terms of this quotation.</p>
<h3>1. What is insured</h3>
@include('insurer.policies._items_pdf')
<table class="cols"><tr><td class="cl"><h3>2. Terms</h3><div class="txt"><ul>
    <li>You carry {{ Rating::percent($product->excess_rate) }} of each loss, and at least TZS {{ number_format($product->excess_min) }}.</li>
    <li>{{ $policy->instalments > 1 ? 'The price is paid in '.$policy->instalments.' monthly payments.' : 'The price is paid once.' }}</li>
    <li>This is an offer. Cover starts only when the policy is issued.</li></ul></div></td><td class="cg"></td>
<td class="cr"><h3>3. Price</h3><table class="qt" style="width:100%">@foreach(['Premium' => $money['premium'], 'VAT' => $money['vat'], 'Insurance levy' => $money['levy'], 'Stamp duty' => $money['stamp_duty']] as $label => $amount)<tr><td>{{ $label }}</td><td class="a">{{ number_format($amount, 2) }}</td></tr>@endforeach
    <tr class="t"><td>Total to pay</td><td class="a">TZS {{ number_format($money['total'], 2) }}</td></tr></table><p class="quiet">{{ Money::words($money['total']) }}</p></td></tr></table>
@if($product->covers || $product->exclusions)<table class="cols"><tr><td class="cl">@if($product->covers)<h3>4. What is covered</h3><div class="txt"><ul>@foreach($list($product->covers) as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif</td><td class="cg"></td><td class="cr">@if($product->exclusions)<h3>{{ $product->covers ? 5 : 4 }}. What is not covered</h3><div class="txt"><ul>@foreach($list($product->exclusions) as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif</td></tr></table>@endif
@if($policy->status !== 'Declined')<table class="acc"><tr><td><b>For {{ $institution?->name ?? 'the company' }}</b><div class="dots"></div>Name and signature @if($stamp)<br><img src="{{ $stamp }}" alt="" style="max-width:36mm;max-height:24mm;margin-top:2mm">@endif</td>
<td style="border-left:.3mm solid #000"><b>I accept this quotation</b><div class="dots"></div>{{ $customer->name }}, signature<div class="dots"></div>Date</td></tr></table>@endif
</x-pdf.page>
