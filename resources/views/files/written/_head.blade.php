@php $home = $paper->institution; $logo = \App\Support\Pictures::data($head['logo']); $contacts = $head['contacts'] ?: implode("\n", array_filter([$home?->phone ? 'Tel: '.$home->phone : null, $home?->email])); @endphp
<table class="s-head"><tr>@if($logo)<td class="s-logo"><img src="{{ $logo }}" alt=""></td>@endif<td><div class="s-name">{{ $home?->name }}</div>@if($head['motto'])<div class="s-motto">{{ $head['motto'] }}</div>@endif</td><td class="s-contacts">{!! nl2br(e(trim(($head['address'] ?: $home?->address)."\n".$contacts))) !!}</td></tr></table>
<div class="s-rule"></div>
