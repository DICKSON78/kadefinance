@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $of = fn (string $type) => $salary->breakdowns->where('type', $type);
    // A long salary still fits on its one page.
    $rows = max($of('Earning')->count(), $of('Deduction')->count(), 1) + $of('Statutory')->count() + $of('Benefit')->count();
    $sides = [['Earnings', $of('Earning'), 'Total earnings', $salary->gross_pay], ['Deductions', $of('Deduction'), 'Total deductions', $salary->total_deductions]];
@endphp
<x-pdf.page :title="$say('Payslip')" :number="$month" :badge="$say($salary->status)" :lang="$language" size="A5 landscape" :institution="$institution" :meta="[$say('Payroll') => $salary->run?->run_no]">
<x-slot:style>@@page{margin:7mm 10mm 11mm}body{font-size:7pt;line-height:1.25}hr{margin:1.6mm 0}.mark img{width:7mm;height:7mm}.mark-name{font-size:11pt}.logo{max-height:11mm}h2.co{font-size:9pt;margin-top:1mm}.brand p{font-size:6.3pt;line-height:1.35}.ttl h1{font-size:14pt}.ttl .no{margin-top:.3mm}.badge{margin-top:.8mm;font-size:6.2pt}.meta{margin-top:.8mm}.meta td{font-size:6.4pt;padding-top:0;padding-bottom:0}
.itm th,.itm td,.itm tr.sub td{background:transparent}.itm th{font-size:6.3pt;padding:.8mm 1.8mm}.itm td{font-size:6.9pt;padding:.7mm 1.8mm}.cols{margin-top:2mm;page-break-inside:auto}.lb{font-size:6pt;margin-bottom:.3mm;text-transform:none;letter-spacing:0;font-weight:600}.led td{font-size:6.9pt;padding:.7mm 0 .4mm}.led tr.tot td{font-size:9.6pt;padding-top:1mm}
.lb,.brand p,.meta td,.foot{color:#2b2f3a}
.facts{width:100%;table-layout:fixed}.facts td{padding:0 2mm 1.1mm 0;vertical-align:top;font-weight:600;font-size:7pt}.facts span{display:block;font-weight:400;font-size:6.1pt;color:#2b2f3a}
.foot{bottom:-5.5mm;padding-top:.8mm;border-top-color:#8f9bb0}.paper{position:fixed;left:-10mm;top:-7mm;width:210mm;height:148mm;z-index:-1}
.slip{width:100%;margin-top:2mm;page-break-inside:avoid}.slip td{vertical-align:bottom;padding:0}.yr{width:100%}.slip .yr td{padding:.3mm 3mm 0 0}.yr span{display:block;color:#2b2f3a;font-size:5.7pt}.yr b{font-size:7.2pt}.slip .bar{width:25mm;padding-left:6mm;text-align:center}.slip .bar img{width:19mm;height:19mm}.slip .bar p{font-size:5.7pt;color:#2b2f3a}
.sg{width:100%;margin-top:{{ $rows > 8 ? 5 : 9 }}mm;table-layout:fixed;page-break-inside:avoid}.slip .sg td{padding:0 6mm 0 0;vertical-align:bottom;font-size:6.4pt}.sg div{border-top:.3mm solid #000;padding-top:.6mm}.sg b{font-weight:600}.sg p{height:3mm;font-size:6.8pt;font-weight:600}
@if($rows > 8).itm td{font-size:6.4pt;padding:.35mm 1.8mm}.itm th{padding:.5mm 1.8mm}.led td{font-size:6.4pt;padding:.35mm 0 .2mm}.facts td{padding-bottom:.6mm}.cols,.slip{margin-top:1.4mm}@endif</x-slot:style>
@isset($paper)<div class="paper"><img src="{{ $paper }}" alt="" style="width:210mm;height:148mm"></div>@endisset
<table class="facts">@foreach(array_chunk($facts, 5) as $row)<tr>@foreach($row as [$label, $value])<td><span>{{ $label }}</span>{{ $value }}</td>@endforeach</tr>@endforeach</table>
<table class="cols"><tr>
    @foreach($sides as [$title, $lines, $sum, $total])<td class="{{ $loop->first ? 'cl' : 'cr' }}"><table class="itm"><thead><tr><th>{{ $say($title) }}</th><th class="r">TZS</th></tr></thead><tbody>@forelse($lines as $line)<tr><td>{{ $say($line->payhead_name) }}</td><td class="r">{{ $n($line->amount) }}</td></tr>@empty<tr><td>{{ $say('None') }}</td><td></td></tr>@endforelse<tr class="sub"><td>{{ $say($sum) }}</td><td class="r">{{ $n($total) }}</td></tr></tbody></table></td>@if($loop->first)<td class="cg"></td>@endif @endforeach
</tr></table>
<table class="cols"><tr>
    <td class="cl">@if($of('Statutory')->isNotEmpty())<div class="lb">{{ $say('Paid by the employer, not taken from pay') }}</div><table class="led">@foreach($of('Statutory') as $line)<tr><td>{{ $say($line->payhead_name) }}</td><td class="am">{{ $n($line->amount) }}</td></tr>@endforeach</table>@endif</td><td class="cg"></td>
    <td class="cr">@if($of('Benefit')->isNotEmpty())<div class="lb">{{ $say('Taxed with the pay, not paid in money') }}</div><table class="led">@foreach($of('Benefit') as $line)<tr><td>{{ $say($line->payhead_name) }}</td><td class="am">{{ $n($line->amount) }}</td></tr>@endforeach</table>@endif<table class="led"><tr class="tot"><td>{{ Str::upper($say('Net pay')) }} (TZS)</td><td class="am"><div>{{ $n($salary->net_pay) }}</div></td></tr></table></td>
</tr></table>
<table class="slip"><tr>
    <td><div class="lb">{{ $say('This year so far') }}, {{ $span }}</div>
        <table class="yr"><tr>@foreach($sofar as $label => $amount)<td><span>{{ $label }}</span><b>{{ number_format($amount) }}</b></td>@endforeach</tr></table>
@if($signing)
<x-pdf.signed :signing="$signing" is-small :say="$say"><td style="vertical-align:top;padding:0 3mm 0 0"><div style="height:7mm"></div><div style="border-top:.3mm solid #000;padding-top:.6mm"><b>{{ $say('Employee signature') }}</b><br>{{ $salary->employee->full_name }}<br>{{ $say('Date') }}:</div></td></x-pdf.signed>
@else
<table class="sg"><tr>
    <td><div><b>{{ $say('Employee signature') }}</b></div></td>
    <td><div><b>{{ $say('Date') }}</b></div></td>
    <td class="last"><p>{{ $salary->approver?->name }}</p><div><b>{{ $say('For the employer') }}</b></div></td>
</tr></table>
@endif
    </td>
    <td class="bar"><img src="{{ \App\Support\QrCode::picture($check, isClear: true) }}" alt=""><p>{{ $say('Scan to check it') }}</p></td>
</tr></table>
</x-pdf.page>
