{{-- The look of the words of a paper, the same while writing, when it is read and in the PDF (so: no flex, no grid). $in is what it stands in. --}}
{{ $in }}{color:#000;font-family:{!! $font ?? 'Poppins' !!};font-size:{{ $look['points'] }}pt;line-height:{{ $look['spacing'] }};word-wrap:break-word}
{{ $in }} p{margin:0 0 8pt}
{{ $in }} h1,{{ $in }} h2,{{ $in }} h3,{{ $in }} h4{font-weight:bold;line-height:1.25;page-break-after:avoid;color:#000}
{{ $in }} h1{font-size:1.45em;margin:14pt 0 6pt}
{{ $in }} h2{font-size:1.2em;margin:12pt 0 5pt}
{{ $in }} h3{font-size:1.05em;margin:10pt 0 4pt}
{{ $in }} h4{font-size:1em;font-style:italic;margin:8pt 0 4pt}
{{ $in }} .w-title{font-size:1.75em;font-weight:bold;line-height:1.2;text-align:center;margin:0 0 8pt}
{{ $in }} .w-subtitle{font-size:1.1em;color:#444;text-align:center;margin:0 0 14pt}
{{ $in }} blockquote,{{ $in }} .w-quote{border-left:3px solid #999;color:#333;font-style:italic;margin:8pt 0 8pt 12pt;padding:2pt 0 2pt 10pt}
{{ $in }} .w-box{border:1px solid #000;padding:6pt 9pt;margin:0 0 8pt}
{{ $in }} .w-sign{border-top:1px solid #000;width:220px;padding-top:3pt;margin-top:34pt}
{{ $in }} ul{list-style:disc outside;margin:0 0 8pt;padding-left:26px}
{{ $in }} ol{list-style:decimal outside;margin:0 0 8pt;padding-left:26px}
{{ $in }} ul ul{list-style-type:circle}{{ $in }} ol ol{list-style-type:lower-alpha}{{ $in }} ol ol ol{list-style-type:lower-roman}
{{ $in }} ol[type=a]{list-style-type:lower-alpha}{{ $in }} ol[type=A]{list-style-type:upper-alpha}{{ $in }} ol[type=i]{list-style-type:lower-roman}{{ $in }} ol[type=I]{list-style-type:upper-roman}
{{ $in }} ul[type=square]{list-style-type:square}{{ $in }} ul[type=circle]{list-style-type:circle}
{{ $in }} li{margin:0 0 3pt}{{ $in }} li p{margin:0}
{{ $in }} table{border-collapse:collapse;margin:0 0 10pt;font-size:1em}
{{ $in }} td,{{ $in }} th{border:1px solid #000;padding:3.5pt 6pt;vertical-align:top;text-align:left;font-size:1em}
{{ $in }} th{background:#ebebeb;font-weight:bold}
{{ $in }} td p,{{ $in }} th p{margin:0 0 3pt}
{{ $in }} .w-plain td,{{ $in }} .w-plain th{border:0;background:none;padding:2pt 6pt 2pt 0}
{{ $in }} hr{border:0;border-top:1px solid #777;margin:8pt 0}
{{ $in }} img{max-width:100%;height:auto}
{{ $in }} img.w-passport{width:35mm;height:45mm;max-width:none;border:1px solid #000}
{{ $in }} a{color:#1F4E9E;text-decoration:underline}
{{ $in }} .w-contents{margin:0 0 12pt}{{ $in }} .w-contents p{margin:0 0 2pt}{{ $in }} .w-contents a{color:#000;text-decoration:none}
{{ $in }} img.w-ink{max-height:40mm}
