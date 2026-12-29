<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $letter->letter_no }}</title><style>@@page{margin:22mm 20mm}body{font-family:"DejaVu Sans",sans-serif;font-size:11px;line-height:1.55;color:#222}h1{font-size:17px;margin:0;color:#2F5D5B}.head{border-bottom:1px solid #2F5D5B;padding-bottom:8px;margin-bottom:20px}.small{color:#555;font-size:9.5px}.subject{font-weight:bold;font-size:12px;margin:22px 0 12px}.sign{margin-top:48px;width:220px;border-top:1px solid #222;padding-top:4px}</style></head><body>
<div class="head"><h1>{{ $letter->institution?->name }}</h1><div class="small">{{ implode(' | ', array_filter([$letter->institution?->address, $letter->institution?->phone, $letter->institution?->email])) }}</div></div>
<div class="small">{{ $letter->letter_no }}<br>{{ $letter->written_on->format('d M Y') }}</div>
<p>{{ $letter->client?->full_name }}<br>{{ $letter->client?->client_no }}@if($letter->client?->address)<br>{{ $letter->client->address }}@endif</p>
<div class="subject">{{ $letter->subject }}</div>
<div>{!! nl2br(e($letter->body)) !!}</div>
<div class="sign">Signature and stamp</div>
</body></html>
