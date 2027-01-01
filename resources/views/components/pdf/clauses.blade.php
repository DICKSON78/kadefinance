@props(['clauses', 'from' => 1])
{{-- Numbered clauses: title => its points, each already safe HTML. An empty point or clause is left out, and the numbers close up.
     A title stands in the row of its first point, so that it is never left alone at the foot of a page. --}}
@php $clauses = array_filter(array_map(fn (array $points): array => array_values(array_filter($points, filled(...))), $clauses)); @endphp
<table class="cls">@foreach($clauses as $title => $points)@foreach($points as $point)
<tr><td class="n">@if($loop->first)<div class="h">{{ $from + $loop->parent->index }}.</div>@endif{{ $from + $loop->parent->index }}.{{ $loop->iteration }}</td><td>@if($loop->first)<div class="h">{{ $title }}</div>@endif{!! $point !!}</td></tr>
@endforeach @endforeach</table>
