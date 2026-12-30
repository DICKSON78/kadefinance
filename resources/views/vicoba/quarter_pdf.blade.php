@php $legal = app(\App\Services\VicobaPapers::class)->legalName($group); @endphp
<x-pdf.page title="Quarterly financial report" :number="$legal" :institution="$group->institution" :meta="['Quarter ended' => $report['end']->format('d F Y'), 'Made under' => 'Regulation 21(2)']">
<x-slot:style>.kade-table{width:100%;border:.38mm solid #000}.kade-table th{background:#ebebeb;font-weight:600;font-size:6.8pt;text-transform:uppercase;text-align:left;padding:1.3mm 2.2mm;border:.3mm solid #000}.kade-table td{padding:1.3mm 2.2mm;border:.3mm solid #000;font-size:7.8pt}.kade-table .text-right{text-align:right}h3{margin:4mm 0 1.5mm}</x-slot:style>
<p class="txt"><b>Reports of basic financial records and other relevant information</b></p>
@include('vicoba._quarter')
<x-pdf.signs :people="[['Prepared by', 'Name'], ['Signature', ''], ['Date', '']]" />
</x-pdf.page>
