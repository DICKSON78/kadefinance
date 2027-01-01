@props(['title', 'number' => null, 'institution' => null, 'lines' => [], 'draft' => null, 'initials' => []])
{{-- A paper that binds two sides: the letterhead in the middle, who they are, numbered clauses, places to sign, then the schedules.
     In it: .made, .who rows, .mid, x-pdf.clauses, x-pdf.sign-here, h2.part for a schedule, .itm and .terms tables. The number of pages is written by PdfPaper::contract(). --}}
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }}{{ $number ? ' '.$number : '' }}</title><style>
<x-pdf.fonts />
@@page{size:A4;margin:16mm 20mm 24mm 22mm}
body,div,p,h1,h2,h3,span,table,tr,td,th,img,hr,ul,ol,li{box-sizing:border-box;margin:0;padding:0}
body{font-family:Poppins,'DejaVu Sans',sans-serif;color:#000;font-size:8.8pt;line-height:1.5}
table{border-collapse:collapse}
.head{text-align:center}.head .logo{max-height:17mm;max-width:60mm}.head .mark{margin:0 auto}.head .mark td{padding:0;vertical-align:middle}.head .mark img{width:9mm;height:9mm;display:block}.head .mark-name{font-size:13pt;font-weight:700;padding-left:2.5mm!important}
.head h2.co{font-size:13pt;font-weight:700;margin-top:2mm;text-transform:uppercase;letter-spacing:.6pt}.head p{color:#333;font-size:7.6pt;line-height:1.5}
.rule{border-top:.6mm solid #000;border-bottom:.2mm solid #000;height:1.1mm;margin:4mm 0 7mm}
h1{text-align:center;font-size:16pt;font-weight:700;text-transform:uppercase;letter-spacing:1.2pt;line-height:1.2}
.no{text-align:center;font-size:8.6pt;margin-top:1.2mm}
.made{margin-top:7mm}
.mid{text-align:center;font-weight:700;letter-spacing:1.4pt;margin:3.5mm 0;page-break-after:avoid}
.who{width:100%}.who td{padding:0;vertical-align:top;text-align:justify}.who td.n{width:9mm}.who td.f{width:40mm;padding-left:5mm;text-align:right}.who tr+tr td{padding-top:2.5mm}
h3{font-size:9pt;font-weight:700;text-transform:uppercase;letter-spacing:.5pt;margin:5.5mm 0 1.5mm;page-break-after:avoid}
.cls{width:100%}.cls td{padding:0 0 1.6mm;vertical-align:top;text-align:justify}.cls td.n{width:9mm;text-align:left}.cls div.h{font-weight:700;text-transform:uppercase;letter-spacing:.4pt;padding:3mm 0 1.4mm;text-align:left}
.cls tr{page-break-inside:avoid}
.ex{width:100%;border-top:.2mm solid #999;page-break-inside:avoid}.ex td{padding:3.5mm 0 3mm;vertical-align:top}.ex td.l{width:48%;padding-right:6mm}.ex p{font-size:7.8pt;color:#333}
.put{width:100%}.put td{padding:0 0 1mm!important;vertical-align:bottom;font-size:7.8pt}.put td.w{width:19mm}.put td.d{border-bottom:.25mm dotted #000;height:8.5mm}.put .stamp{max-width:42mm;max-height:28mm}
h2.part{page-break-before:always;text-align:center;font-size:11.5pt;font-weight:700;text-transform:uppercase;letter-spacing:.8pt}h2.part.stays{page-break-before:auto;margin-top:9mm}.part-of{text-align:center;color:#333;font-size:7.8pt;margin:.5mm 0 4mm;page-break-after:avoid}
.terms{width:100%}.terms td{padding:1.5mm 1mm;border-bottom:.2mm solid #bbb;vertical-align:top;font-size:8.3pt}.terms td.k{width:38%;color:#333}.terms td.n{width:8mm}.terms tr{page-break-inside:avoid}.terms tr:first-child td{border-top:.4mm solid #000}.terms tr:last-child td{border-bottom:.4mm solid #000}.terms tr.sum td{font-weight:700}
.itm{width:100%;border-top:.4mm solid #000;border-bottom:.4mm solid #000}.itm th{font-weight:700;font-size:7.4pt;padding:1.6mm 1.5mm;border-bottom:.3mm solid #000;text-align:left}.itm td{padding:1.4mm 1.5mm;border-bottom:.2mm solid #ccc;font-size:8pt;vertical-align:top}.itm tr{page-break-inside:avoid}.itm .r{text-align:right;white-space:nowrap}.itm tr.sub td{font-weight:700;border-top:.3mm solid #000;border-bottom:0}
.quiet{color:#333;font-size:7.6pt;margin-top:3mm}ul{padding-left:5mm}li{margin-bottom:.8mm}
.water{position:fixed;top:95mm;left:-10mm;width:190mm;text-align:center;font-size:80pt;font-weight:700;letter-spacing:10pt;color:#efefef;transform:rotate(-35deg);z-index:-1}
.face{width:35mm;height:45mm;border:.3mm solid #000;text-align:center;color:#777;font-size:7pt}.face img{width:35mm;height:45mm;display:block}.face p{padding-top:20mm}
.foot{position:fixed;left:0;right:0;bottom:-15mm;border-top:.2mm solid #999;padding-top:1.8mm;color:#444;font-size:6.8pt}.foot table{width:100%}.foot td{padding:0;width:25%;white-space:nowrap}.foot td.i{width:50%;text-align:center;white-space:nowrap}
</style></head><body>
<div class="foot"><table><tr><td>{{ $title }}{{ $number ? ', '.$number : '' }}</td><td class="i">@foreach($initials as $who){{ $who }} ........................ &nbsp; &nbsp; @endforeach</td><td></td></tr></table></div>
@if($draft)<div class="water">{{ $draft }}</div>@endif
<div class="head"><x-pdf.brand :institution="$institution" :lines="$lines" /></div>
<div class="rule"></div>
<h1>{{ $title }}</h1>
@if($number)<p class="no">No. <b>{{ $number }}</b></p>@endif
{{ $slot }}
</body></html>
