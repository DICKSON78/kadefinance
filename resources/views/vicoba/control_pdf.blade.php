@php use App\Services\VicobaControl; @endphp
<x-pdf.page title="Ripoti ya udhibiti wa ndani" :number="$report->report_no" :institution="$group->institution" lang="sw" :meta="['Kikundi' => $group->name, 'Kuanzia' => $report->from_day->format('d/m/Y'), 'Hadi' => $report->to_day->format('d/m/Y')]">
<p class="txt">Imeandaliwa kwa kanuni ya 26 ya GN 678 ya mwaka 2019 na <b>{{ $report->controller_name }}</b>, kwa ajili ya wanachama wa {{ $group->name }}.</p>
<h3>Vilivyoangaliwa</h3>
<table class="itm"><thead><tr><th>Sehemu</th><th style="width:38mm">Matokeo</th></tr></thead><tbody>@foreach(VicobaControl::CHECKS as $key => $part)<tr><td>{{ $part[2] }}</td><td>{{ ($report->checks[$key] ?? null) === 'bad' ? 'Hakiko sawa' : 'Kiko sawa' }}</td></tr>@endforeach</tbody></table>
<h3>Takwimu kutoka kwenye vitabu</h3>
<table class="itm"><tbody>@foreach($report->figures ?? [] as $key => $one)<tr><td>{{ VicobaControl::IN_SWAHILI[$key] ?? $one['label'] }}</td><td class="r" style="width:50mm">{{ str_replace(' of ', ' kati ya ', $one['value']) }}</td></tr>@endforeach</tbody></table>
<h3>Kilichogundulika</h3><p class="txt">{!! $report->findings ? nl2br(e($report->findings)) : 'Hakuna tatizo lililogundulika.' !!}</p>
<h3>Ushauri</h3><p class="txt">{!! $report->advice ? nl2br(e($report->advice)) : 'Hakuna.' !!}</p>
@if($report->presented_on)<p class="quiet">Ilisomwa kwa wanachama tarehe {{ $report->presented_on->format('d/m/Y') }}{{ $report->settled_on ? ', na yaliyogundulika yalirekebishwa tarehe '.$report->settled_on->format('d/m/Y') : '' }}.</p>@endif
<x-pdf.signs :people="[['Mdhibiti wa ndani', $report->controller_name], ['Mwenyekiti', 'Jina na sahihi'], ['Tarehe', '']]" />
</x-pdf.page>
