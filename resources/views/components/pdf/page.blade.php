@props(['title', 'number' => null, 'badge' => null, 'meta' => [], 'institution' => null, 'lines' => [], 'size' => 'A4', 'foot' => null, 'stamp' => null, 'lang' => 'en'])
{{-- Every PDF of the system: black and white, the logo alone in colour. Laid out with tables, as dompdf knows no flex.
     In it: .kpi figures, .itm tables, .led lines with a .tot, .two and .cols for two sides, .note, .signs. --}}
<!DOCTYPE html>
<html lang="{{ $lang }}"><head><meta charset="utf-8"><title>{{ $title }}{{ $number ? ' '.$number : '' }}</title><style>
<x-pdf.fonts />
@@page{size:{{ $size }};margin:14mm 14mm 20mm}
body,div,p,h1,h2,h3,span,table,tr,td,th,img,hr,ul,ol,li{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,'DejaVu Sans',sans-serif;color:#000;font-size:8.6pt;line-height:1.35}
table{border-collapse:collapse}
.top{width:100%}.top>tbody>tr>td,.top>tr>td{padding:0;vertical-align:top}.top td.tr{text-align:right;width:52%}
.logo{max-height:15mm;max-width:55mm}
.mark td{padding:0;vertical-align:middle}.mark img{width:10mm;height:10mm;display:block}.mark-name{font-size:15pt;font-weight:700;padding-left:2.5mm!important}
h2.co{font-size:11pt;font-weight:700;margin-top:3mm}
.brand p{color:#444;font-size:7.4pt;line-height:1.5}
.ttl h1{font-size:20pt;font-weight:700;line-height:1.1;text-transform:uppercase}
.ttl h1.long{font-size:14pt}
.ttl .no{font-weight:700;font-size:9pt;margin-top:1mm}
.badge{display:inline-block;border:.3mm solid #000;border-radius:3mm;padding:.3mm 3mm;font-size:7pt;font-weight:700;margin-top:1.5mm;text-transform:uppercase}
.meta{margin-left:auto;margin-top:2.5mm}.meta td{padding:.4mm 0 .4mm 6mm;text-align:right;font-size:7.6pt;color:#444}.meta td.v{color:#000;font-weight:600;padding-left:3mm}
hr{border:0;border-top:.3mm solid #bbb;margin:6mm 0 5mm}
.two{width:100%;table-layout:fixed}.two td{vertical-align:top;padding:0 3mm 0 0}
.lb{color:#555;font-size:6.6pt;text-transform:uppercase;letter-spacing:.8pt;margin-bottom:1mm}
.big{font-weight:700;font-size:10pt}
h3{font-size:8.4pt;font-weight:700;text-transform:uppercase;letter-spacing:.6pt;margin:6mm 0 2mm;page-break-after:avoid}
.itm{width:100%;border:.38mm solid #000}
.itm th{background:#ebebeb;font-weight:600;font-size:7pt;text-transform:uppercase;letter-spacing:.3pt;padding:1.7mm 2.2mm;border:.3mm solid #000;text-align:left}
.itm td{padding:1.7mm 2.2mm;border:.3mm solid #000;font-size:8pt;vertical-align:top}
.itm tbody th{text-transform:none;letter-spacing:0;font-size:7.8pt}
.itm tr{page-break-inside:avoid}
.itm .r{text-align:right}.itm td.r{white-space:nowrap}
.itm tr.sub td{background:#f5f5f5;font-weight:700}
.itm.tight th{font-size:6pt;padding:1.2mm 1.3mm}.itm.tight td{font-size:6.6pt;padding:1.2mm 1.3mm}
.kpi{width:100%;table-layout:fixed;border:.38mm solid #000}
.kpi td{border:.3mm solid #000;padding:2.4mm 2.8mm;vertical-align:top}
.kpi span{display:block;color:#555;font-size:6.6pt;text-transform:uppercase;letter-spacing:.5pt}
.kpi b{display:block;font-size:11pt;font-weight:700;margin-top:.6mm}
.kpi p{color:#444;font-size:6.8pt;margin-top:.3mm}
.cols{width:100%;margin-top:6mm;table-layout:fixed;page-break-inside:avoid}.cols>tbody>tr>td,.cols>tr>td{vertical-align:top;padding:0}
.cols .cl{width:47%}.cols .cg{width:6%}.cols .cr{width:47%}.cols h3{margin-top:0}
.led{width:100%}.led td{padding:2mm 0 1mm;vertical-align:bottom;font-size:8.6pt;border-bottom:.25mm dotted #000}
.led td.am{text-align:right;white-space:nowrap}
.led tr.tot td{font-weight:700;font-size:10.5pt;padding-top:3.4mm;border-bottom:0}
.led tr.tot td.am div{border-top:.38mm solid #000;border-bottom:1.1mm double #000;padding:1.2mm 0 .7mm}
.note{margin-top:5mm;border:.3mm solid #000;padding:2.5mm 3mm;font-size:7.8pt}
.txt{font-size:8.2pt;line-height:1.5}.txt ul,ul.txt{padding-left:5mm}.txt li{margin-bottom:1mm}
.quiet{color:#444;font-size:7.4pt;margin-top:2mm}
.signs{width:100%;margin-top:11mm;page-break-inside:avoid}.signs td{width:33.3%;padding:0 6mm 5mm 0;vertical-align:top;font-size:7.8pt}.signs tr+tr td{padding-top:9mm}
.signs .line{border-top:.3mm solid #000;padding-top:1.5mm;font-weight:600}.signs p{color:#444;font-size:7.2pt}
.stamp{max-width:46mm;max-height:31mm}
.stamped{text-align:right;margin-top:5mm;page-break-inside:avoid}
.face{width:35mm;height:45mm;border:.3mm solid #000;text-align:center;color:#777;font-size:7pt}.face img{width:35mm;height:45mm;display:block}.face p{padding-top:20mm}
.faced{width:100%}.faced>tbody>tr>td,.faced>tr>td{padding:0;vertical-align:top}.faced td.f{width:39mm;padding-left:4mm}
.foot{position:fixed;left:0;right:0;bottom:-11mm;border-top:.25mm solid #bbb;padding-top:2mm;text-align:center;color:#555;font-size:6.6pt}
.pn:after{content:counter(page)}
{{ $style ?? '' }}
</style></head><body>
<div class="foot">{{ implode(' · ', array_filter([$institution?->name, $institution?->phone, $foot ?? ($lang === 'sw' ? 'Imechapishwa '.now()->format('d/m/Y, H:i') : 'Printed '.now()->format('d M Y, H:i')), 'FedhaDesk'])) }} · {{ $lang === 'sw' ? 'Ukurasa' : 'Page' }} <span class="pn"></span></div>
<table class="top"><tr>
    <td class="brand"><x-pdf.brand :institution="$institution" :lines="$lines" /></td>
    <td class="tr ttl"><h1 class="{{ mb_strlen($title) > 18 ? 'long' : '' }}">{{ $title }}</h1>@if($number)<div class="no">{{ $number }}</div>@endif @if($badge)<span class="badge">{{ $badge }}</span>@endif
        @if($meta = array_filter($meta, fn ($value) => filled($value)))<table class="meta">@foreach($meta as $label => $value)<tr><td>{{ $label }}</td><td class="v">{{ $value }}</td></tr>@endforeach</table>@endif</td>
</tr></table>
<hr>
{{ $slot }}
@if($stamp)<div class="stamped"><img class="stamp" src="{{ $stamp }}" alt=""></div>@endif
</body></html>
