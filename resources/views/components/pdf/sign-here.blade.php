@props(['as', 'name' => null, 'about' => null, 'stamp' => null, 'asks' => ['Signature', 'Date']])
{{-- One side signs here: who they are on the left, lines to write on at the right, and the stamp of a company. --}}
<table class="ex"><tr><td class="l">Signed by {{ $as }}@if($name)<br><b>{{ $name }}</b>@endif @if($about)<p>{{ $about }}</p>@endif
@if($stamp)<div style="margin-top:2mm"><img style="max-width:42mm;max-height:28mm;display:block" src="{{ $stamp }}" alt=""></div>@endif</td>
<td><table class="put">@foreach($asks as $ask)<tr><td class="w">{{ $ask }}</td><td class="d"></td></tr>@endforeach</table></td></tr></table>
