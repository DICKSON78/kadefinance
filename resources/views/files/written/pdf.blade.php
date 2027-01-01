@php
    use App\Models\OfficePaper; use App\Models\OfficePaperStep; use App\Support\Pictures;
    $sw = $look['language'] === 'sw'; $say = fn (string $en, string $in) => $sw ? $in : $en; $passports = $attached->where('type', OfficePaper::PASSPORT)->filter(fn ($one) => isset($shown[$one->id])); $stamp = $paper->isAgreed() ? Pictures::data($paper->stamp_path) : null;
    $mark = match ($paper->status) { OfficePaper::WAITING => $say('NOT APPROVED YET', 'BADO HAIJAIDHINISHWA'), OfficePaper::REFUSED => $say('REFUSED', 'IMEKATALIWA'), OfficePaper::CANCELLED => $say('WITHDRAWN', 'IMEONDOLEWA'), default => $look['watermark'] };
@endphp
<!DOCTYPE html>
<html lang="{{ $sw ? 'sw' : 'en' }}"><head><meta charset="utf-8"><title>{{ $paper->title }}</title><style>
<x-pdf.fonts />
@@page{margin:{{ $look['top'] }}mm {{ $look['right'] }}mm {{ $look['bottom'] }}mm {{ $look['left'] }}mm}
body{margin:0;font-family:Poppins,"DejaVu Sans",sans-serif}
@include('files.written._head_css')
@include('files.written._look', ['in' => '.w'])
.page-break{page-break-after:always;height:0;margin:0}
.run{position:fixed;left:0;right:0;font-size:8pt;color:#555}
.run.is-top{top:-{{ max(6, $look['top'] * .6) }}mm}.run.is-foot{bottom:-{{ max(5, $look['bottom'] * .32) }}mm;text-align:center}
.water{position:fixed;top:38%;left:-10%;width:120%;text-align:center;font-size:{{ mb_strlen((string) $mark) > 14 ? 42 : 64 }}pt;font-weight:bold;letter-spacing:4pt;color:#ececef;transform:rotate(-32deg);z-index:-1}
.ends{width:100%;margin-top:16pt;border-collapse:collapse;font-size:8.6pt;line-height:1.35}.ends td{vertical-align:top;padding:0 5mm 5mm 0;width:33.3%}.ends tr{page-break-inside:avoid}
.ends .ink{height:42pt}.ends .ink img{max-height:42pt;max-width:140pt}.ends .by{border-top:1px solid #000;padding-top:2pt}.ends b{display:block;font-size:9pt}.ends .small{color:#444;font-size:7.6pt}
.check{width:100%;margin-top:4pt;border-top:1px solid #bbb;font-size:7.6pt;color:#444;line-height:1.4;page-break-inside:avoid}.check td{padding:5pt 0 0;vertical-align:top}.check img{width:52pt;height:52pt}
.att{font-size:9pt;margin:14pt 0 0;page-break-inside:avoid}.att td{padding:0 8pt 4pt 0;vertical-align:top;font-size:8pt;text-align:center}.att img{width:35mm;height:45mm;border:1px solid #000}
.annex{page-break-before:always}.annex p{font-size:9pt;font-weight:bold;margin:0 0 6pt}.annex img{max-width:100%;max-height:{{ $look['orientation'] === 'landscape' ? 125 : 215 }}mm}
</style></head><body>
@if(filled($mark))<div class="water">{{ $mark }}</div>@endif
@if(filled($look['header']))<div class="run is-top">{{ $look['header'] }}</div>@endif
@if(filled($look['footer']))<div class="run is-foot">{{ $look['footer'] }}</div>@endif
@if($look['letterhead'])@include('files.written._head')@endif
<div class="w">{!! $html !!}</div>
@php $author = $paper->hasInk() ? $signed->firstWhere('position', 0) : null; $signed = $signed->reject(fn ($one) => $one === $author)->values(); @endphp
@if($signed->isNotEmpty())
<table class="ends">@foreach($signed->chunk(3) as $row)<tr>@foreach($row as $step)<td><div class="ink">@if($ink = Pictures::data($step->signature_path))<img src="{{ $ink }}" alt="">@endif</div><div class="by"><span class="small">{{ $step->position === 0 ? $say('Asked by', 'Mwombaji') : ($loop->parent->last && $loop->last && $paper->isAgreed() ? $say('Approved by', 'Ameidhinisha') : $say('Agreed to by', 'Amekubali')) }}</span><b>{{ $step->name }}</b>{{ $step->title }}@if($step->as && $step->as !== $step->title)<br>{{ $step->as }}@endif<br><span class="small">{{ $step->decided_at->format('d/m/Y H:i') }}@if($step->note && $step->position > 0)<br>{{ Str::limit($step->note, 120) }}@endif</span></div></td>@endforeach @for($i = $row->count(); $i < 3; $i++)<td>@if($loop->last && $i === 2 && $stamp)<img src="{{ $stamp }}" style="max-width:38mm;max-height:34mm" alt="">@endif</td>@endfor</tr>@endforeach
@if($stamp && $signed->count() % 3 === 0)<tr><td></td><td></td><td><img src="{{ $stamp }}" style="max-width:38mm;max-height:34mm" alt=""></td></tr>@endif</table>
@endif
@if($attached->isNotEmpty())<div class="att"><b>{{ $say('Attached', 'Viambatanisho') }}:</b> {{ $attached->values()->map(fn ($one, $at) => ($at + 1).'. '.$one->type.' ('.$one->name.')')->implode('; ') }}@if($passports->isNotEmpty())<table style="margin-top:6pt"><tr>@foreach($passports->take(4) as $one)<td><img src="{{ $shown[$one->id] }}" alt=""></td>@endforeach</tr></table>@endif</div>@endif
@if($paper->check_code)<table class="check"><tr><td style="width:60pt"><img src="{{ $qr }}" alt=""></td><td>{{ $paper->number }}. @if($author){{ $author->name }}, {{ $author->decided_at->format('d/m/Y H:i') }}. @endif {{ $say('Signed electronically in FedhaDesk. To see whether this paper is true, scan the code, or open', 'Imesainiwa kielektroniki kwenye FedhaDesk. Kuhakiki kama karatasi hii ni halali, scan alama hii, au fungua') }} {{ route('letters.check') }} {{ $say('and write', 'kisha andika') }} <b>{{ implode('-', str_split($paper->check_code, 4)) }}</b>.</td></tr></table>@endif
@foreach($attached as $one)@if($one->type !== OfficePaper::PASSPORT && isset($shown[$one->id]))<div class="annex"><p>{{ $say('Attachment', 'Kiambatanisho') }} {{ $loop->iteration }}: {{ $one->type }}</p><img src="{{ $shown[$one->id] }}" alt=""></div>@endif @endforeach
</body></html>
