@props(['people'])
{{-- Places to sign, three in a row: who signs => the name under it. --}}
<table class="signs">@foreach(array_chunk($people, 3) as $row)<tr>@foreach($row as [$who, $name])<td><div class="line">{{ $who }}</div><p>{{ $name }}</p></td>@endforeach @for($i = count($row); $i < 3; $i++)<td></td>@endfor</tr>@endforeach</table>
