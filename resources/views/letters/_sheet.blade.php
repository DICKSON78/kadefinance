@php
    use App\Models\Letter;
    use App\Support\Pictures;
    $home = $letter->institution; $head = \App\Services\Stamp::letterhead((int) $letter->institution_id);
    $logo = Pictures::data($head['logo']); $isSealed = $letter->signed_at !== null; $plain = $part ?? 'all';
    $contacts = $head['contacts'] ?: implode("\n", array_filter([$home?->phone ? 'Tel: '.$home->phone : null, $home?->email]));
@endphp
@if($plain !== 'end')
<table class="s-head"><tr>@if($logo)<td class="s-logo"><img src="{{ $logo }}" alt=""></td>@endif<td><div class="s-name">{{ $home?->name }}</div>@if($head['motto'])<div class="s-motto">{{ $head['motto'] }}</div>@endif</td><td class="s-contacts">{!! nl2br(e(trim(($head['address'] ?: $home?->address)."\n".$contacts))) !!}</td></tr></table>
<div class="s-rule"></div>
@endif
@if($plain === 'all')
@if($letter->status !== Letter::SIGNED)<div class="s-mark {{ $letter->status === Letter::CANCELLED ? 'is-cancelled' : '' }}">{{ $letter->status === Letter::CANCELLED ? 'CANCELLED' : 'NOT SIGNED' }}</div>@endif
<table class="s-ref"><tr><td>Ref: <b>{{ $letter->letter_no }}</b></td><td style="text-align:right">{{ $letter->written_on->format('d F Y') }}</td></tr></table>
<div class="s-to"><b>{{ $letter->receiver() }}</b>@if($letter->client)<br>{{ $letter->client->client_no }}@endif
@if($address = $letter->to_address ?: $letter->client?->address)<br>{!! nl2br(e($address)) !!}@endif</div>
<div class="s-subject">Re: {{ $letter->subject }}</div>
<div class="s-words">{!! $letter->words() !!}</div>
@endif
@if($plain !== 'start')
<div class="s-close"><div>Yours faithfully,</div>
@if($isSealed)
@if($ink = Pictures::data($letter->signature_path))<img class="s-ink" src="{{ $ink }}" alt="Signature of {{ $letter->signer_name }}">@endif
@if($stamp = Pictures::data($letter->stamp_path))<img class="s-stamp" src="{{ $stamp }}" alt="Stamp">@endif
@else<div class="s-empty">Signature and stamp come here</div>@endif
<div class="s-by"><div>{{ $letter->signer_name ?: $letter->signer?->name }}</div>{{ $isSealed ? $letter->signer_title : $letter->signer?->signature_title }}<br>{{ $home?->name }}</div></div>
@if($letter->copies_to)<div class="s-cc">Copy to: {{ $letter->copies_to }}</div>@endif
<div class="s-foot">@if($head['footer']){{ $head['footer'] }}<br>@endif
@if($letter->check_code)To see whether this letter is true, open {{ route('letters.check') }} and write the code <b>{{ implode('-', str_split($letter->check_code, 4)) }}</b>@endif</div>
@endif
