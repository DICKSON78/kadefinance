@props(['people', 'stamp' => null])
{{-- Places to sign, three in a row: who signs => the name under it. One marked with true stands for the institution: its stamp comes beside it. --}}
@php
    $own = $stamp ? array_values(array_filter($people, fn (array $one) => $one[2] ?? false)) : [];
    $rows = array_chunk($own ? array_values(array_filter($people, fn (array $one) => ! ($one[2] ?? false))) : $people, 3);
@endphp
<table class="signs">@foreach($rows as $row)<tr>@foreach($row as $one)<td><div class="line">{{ $one[0] }}</div><p>{{ $one[1] }}</p></td>@endforeach @for($i = count($row); $i < 3; $i++)<td></td>@endfor</tr>@endforeach
@foreach($own as $one)<tr class="own"><td style="padding-top:{{ $rows ? '20mm' : '14mm' }}"><div class="line">{{ $one[0] }}</div><p>{{ $one[1] }}</p></td><td style="padding-top:0"><img class="stamp" src="{{ $stamp }}" alt=""></td><td></td></tr>@endforeach</table>
