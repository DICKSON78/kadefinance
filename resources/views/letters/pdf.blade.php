<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><title>{{ $letter->letter_no }}</title><style>
<x-pdf.fonts />
@@page{margin:16mm 20mm}body{margin:0;font-family:Poppins,"DejaVu Sans",sans-serif;font-size:12.5px}@include('letters._sheet_css')</style></head>
<body><div class="sheet">@include('letters._sheet')</div></body></html>
