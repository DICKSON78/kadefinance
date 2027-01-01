@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $person = $salary->employee;
    $of = fn (string $type) => $salary->breakdowns->where('type', $type);
    $month = \Carbon\Carbon::createFromFormat('!Y-m', $salary->payroll_month)->format('F Y');
@endphp
<x-pdf.page title="Payslip" :number="$month" :badge="$salary->status" size="A5 landscape" :institution="$institution" :meta="['Payroll' => $salary->run?->run_no, 'Paid on' => $salary->payment_date?->format('d M Y'), 'Paid by' => $salary->payment_date ? str_replace('_', ' ', (string) $salary->payment_mode) : null]">
<x-slot:style>@@page{margin:8mm 10mm 13mm}body{font-size:7.4pt}hr{margin:2.5mm 0}.mark img{width:8mm;height:8mm}.mark-name{font-size:12pt}h2.co{font-size:9.5pt;margin-top:1.5mm}.brand p{font-size:6.6pt}.ttl h1{font-size:16pt}.meta{margin-top:1.5mm}.meta td{font-size:6.8pt}.itm th{font-size:6.4pt;padding:1.1mm 2mm}.itm td{font-size:7.2pt;padding:1mm 2mm}.cols{margin-top:3mm;page-break-inside:auto}.lb{font-size:6pt;margin-bottom:.3mm}.led td{font-size:7.2pt;padding:1mm 0 .6mm}.led tr.tot td{font-size:10pt;padding-top:1.5mm}.who{width:100%}.who td{padding:0 3mm 0 0;vertical-align:top;font-weight:600}.who .lb{font-weight:400}.foot{bottom:-8mm;padding-top:1.5mm}</x-slot:style>
<table class="who"><tr>@foreach(['Employee' => $person->full_name, 'Number' => $person->emp_no, 'Position' => $person->designation, 'Department' => $person->department, 'Paid to' => $person->payPlace(), 'Days worked, not paid' => $salary->present_days.', '.$salary->lop_days] as $label => $value)<td><div class="lb">{{ $label }}</div>{{ $value ?: '—' }}</td>@endforeach</tr></table>
<table class="cols"><tr>
    <td class="cl"><table class="itm"><thead><tr><th>Earnings</th><th class="r">TZS</th></tr></thead><tbody>@foreach($of('Earning') as $line)<tr><td>{{ $line->payhead_name }}</td><td class="r">{{ $n($line->amount) }}</td></tr>@endforeach<tr class="sub"><td>Gross pay</td><td class="r">{{ $n($salary->gross_pay) }}</td></tr></tbody></table></td><td class="cg"></td>
    <td class="cr"><table class="itm"><thead><tr><th>Deductions</th><th class="r">TZS</th></tr></thead><tbody>@forelse($of('Deduction') as $line)<tr><td>{{ $line->payhead_name }}</td><td class="r">{{ $n($line->amount) }}</td></tr>@empty<tr><td>None</td><td></td></tr>@endforelse<tr class="sub"><td>Total deductions</td><td class="r">{{ $n($salary->total_deductions) }}</td></tr></tbody></table></td>
</tr></table>
<table class="cols"><tr>
    <td class="cl">@if($of('Statutory')->isNotEmpty())<div class="lb">Paid by the employer, not taken from pay</div><table class="led">@foreach($of('Statutory') as $line)<tr><td>{{ $line->payhead_name }}</td><td class="am">{{ $n($line->amount) }}</td></tr>@endforeach</table>@endif @if($of('Benefit')->isNotEmpty())<div class="lb">Taxed with the pay, not paid in money</div><table class="led">@foreach($of('Benefit') as $line)<tr><td>{{ $line->payhead_name }}</td><td class="am">{{ $n($line->amount) }}</td></tr>@endforeach</table>@endif</td><td class="cg"></td>
    <td class="cr"><table class="led"><tr class="tot"><td>NET PAY (TZS)</td><td class="am"><div>{{ $n($salary->net_pay) }}</div></td></tr></table></td>
</tr></table>
@if($signing)<x-pdf.signed :signing="$signing" is-small />@endif
</x-pdf.page>
