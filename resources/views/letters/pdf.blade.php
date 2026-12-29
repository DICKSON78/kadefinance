@php $all = $letter->receiver().$letter->to_address.$letter->subject.$letter->body.$letter->signer_name.$letter->institution?->name; $hasTimes = mb_convert_encoding(mb_convert_encoding($all, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $all; @endphp
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $letter->letter_no }}</title><style>@@page{margin:16mm 20mm}body{margin:0;font-family:{!! $hasTimes ? 'Times,serif' : '"DejaVu Serif",serif' !!};font-size:{{ $hasTimes ? 15 : 12.5 }}px}@include('letters._sheet_css')</style></head>
<body><div class="sheet">@include('letters._sheet')</div></body></html>
