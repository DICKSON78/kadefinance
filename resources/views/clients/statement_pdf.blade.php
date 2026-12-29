<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>Statement</title>
<style>body{font-family:"DejaVu Sans",sans-serif;font-size:9.5px;color:#222}h1{font-size:16px;margin:0}h2{font-size:12px;margin:2px 0 12px;font-weight:normal;color:#555}h3{font-size:11px;margin:16px 0 5px}.top td{vertical-align:top;padding:0 0 10px}table{width:100%;border-collapse:collapse}.lines th{text-align:left;border-bottom:1px solid #2F5D5B;padding:4px 3px;font-size:8.5px}.lines td{padding:4px 3px;border-bottom:1px solid #e5e7eb}.num{text-align:right!important;white-space:nowrap}.total td{font-weight:bold;border-top:1px solid #2F5D5B}</style></head>
<body>
<table class="top"><tr><td><h1>{{ $institution?->name }}</h1><h2>{{ $client->branch?->name }}{{ $client->branch?->phone ? ', '.$client->branch->phone : '' }}</h2></td><td style="text-align:right"><h1>Statement</h1><h2>{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}</h2></td></tr></table>
<p><strong>{{ $client->full_name }}</strong><br>{{ $client->client_no }}{{ $client->phone ? ', '.$client->phone : '' }}</p>
@include('clients._statement')
<p style="margin-top:20px;color:#555">Printed on {{ now()->format('d M Y, H:i') }}. All amounts are in TZS.</p>
</body></html>
