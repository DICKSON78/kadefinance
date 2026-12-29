<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Quarterly report</title><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:10px;color:#111} h1{font-size:14px;text-align:center;margin:0} .sub{text-align:center;margin:4px 0 12px} h3{font-size:11px;margin:12px 0 4px}
table{width:100%;border-collapse:collapse} th,td{border:1px solid #888;padding:4px 6px;text-align:left} th{background:#eef3f2} .text-right{text-align:right}</style></head><body>
@php $legal = app(\App\Services\VicobaPapers::class)->legalName($group); @endphp
<h1>REPORTS OF BASIC FINANCIAL RECORDS AND OTHER RELEVANT INFORMATION</h1><p class="sub">(Made under regulation 21(2))<br>For the quarter ended {{ $report['end']->format('d F Y') }}</p>
@include('vicoba._quarter')
<p style="margin-top:26px">Prepared by: ______________________________ &nbsp; Signature: ____________________ &nbsp; Date: ______________</p></body></html>
