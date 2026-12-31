<x-pdf.page title="Statement" :number="$client->client_no" :institution="$institution" :stamp="\App\Services\Stamp::onPaper($institution)" :meta="['From' => $from->format('d M Y'), 'To' => $to->format('d M Y'), 'Branch' => $client->branch?->name, 'Currency' => 'TZS']">
<x-slot:style>.lines{width:100%;border:.38mm solid #000}.lines th{background:#ebebeb;font-weight:600;font-size:6.8pt;text-transform:uppercase;padding:1.7mm 2mm;border:.3mm solid #000;text-align:left}.lines td{padding:1.6mm 2mm;border:.3mm solid #000;font-size:7.8pt}.lines .num{text-align:right;white-space:nowrap}.lines .total td{background:#f5f5f5;font-weight:700}.lines tr{page-break-inside:avoid}body>p{margin-top:2mm}</x-slot:style>
<table class="two"><tr>
    <td><div class="lb">For</div><div class="big">{{ $client->full_name }}</div></td>
    <td><div class="lb">Contact</div>{{ $client->phone ?: '—' }}@if($client->address)<br>{{ $client->address }}@endif</td>
</tr></table>
@include('clients._statement')
</x-pdf.page>
