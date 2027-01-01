@props(['signing', 'isSmall' => false, 'say' => null])
{{-- The signatures of a finished round, the stamp, and the code with which anybody can check the paper. --}}
@php
    $say ??= fn (string $words): string => $words;
    $picture = fn (?string $path) => \App\Support\Pictures::data($path); $address = route('signings.check', $signing->check_code); $stamp = $picture($signing->stamp_path);
    $style = $isSmall ? ['ink' => '7mm', 'stamp' => '15mm', 'qr' => '11mm', 'top' => '2mm', 'text' => '6.2pt'] : ['ink' => '13mm', 'stamp' => '27mm', 'qr' => '19mm', 'top' => '8mm', 'text' => '7.2pt'];
@endphp
@if($isSmall)
{{-- On a small paper everything stands in one row; the slot is a place for one more to sign by hand. The paper has a code of its own to check it with. --}}
<table style="width:100%;margin-top:1.5mm;page-break-inside:avoid;font-size:5.8pt;line-height:1.2"><tr>
    {{ $slot }}
    @foreach($signing->signatures as $one)
        <td style="vertical-align:top;padding:0 3mm 0 0"><div style="height:7mm">@if($ink = $picture($one->signature_path))<img src="{{ $ink }}" alt="" style="height:7mm;max-width:28mm">@endif</div>
            <div style="border-top:.3mm solid #000;padding-top:.6mm"><b>{{ $say($signing->plan()[$one->step - 1][0]) }}</b><br>{{ $one->name }}<br>{{ $one->signed_at->format('d M Y, H:i') }}</div></td>
    @endforeach
    @if($stamp)<td style="vertical-align:top;width:15mm;padding:0 2mm 0 0"><img src="{{ $stamp }}" alt="" style="width:14mm;height:14mm"></td>@endif
</tr></table>
@else
<table style="width:100%;margin-top:{{ $style['top'] }};page-break-inside:avoid;font-size:{{ $style['text'] }}"><tr>
    @foreach($signing->signatures as $one)
        <td style="vertical-align:bottom;padding:0 5mm 0 0"><div style="height:{{ $style['ink'] }}">@if($ink = $picture($one->signature_path))<img src="{{ $ink }}" alt="" style="height:{{ $style['ink'] }};max-width:38mm">@endif</div>
            <div style="border-top:.3mm solid #000;padding-top:1mm"><b>{{ $signing->plan()[$one->step - 1][0] }}</b><br>{{ $one->name }}<br>{{ $one->title ?: ' ' }}<br>{{ $one->signed_at->format('d M Y, H:i') }}</div></td>
    @endforeach
    @if($stamp)<td style="vertical-align:bottom;text-align:center;width:{{ $style['stamp'] }}"><img src="{{ $stamp }}" alt="" style="width:{{ $style['stamp'] }};height:{{ $style['stamp'] }}"></td>@endif
</tr></table>
<table style="width:100%;margin-top:{{ $isSmall ? '1.5mm' : '4mm' }};page-break-inside:avoid;font-size:{{ $isSmall ? '5.8pt' : '6.8pt' }}"><tr><td style="width:{{ $style['qr'] }};padding:0 2.5mm 0 0;vertical-align:middle"><img src="{{ \App\Support\QrCode::picture($address) }}" alt="" style="width:{{ $style['qr'] }};height:{{ $style['qr'] }}"></td>
    <td style="vertical-align:middle;color:#444">Signed in the system. To see whether this paper is true, scan the square or open {{ Str::beforeLast($address, '/') }} and write the code <b style="color:#000;white-space:nowrap">{{ $signing->code() }}</b></td></tr></table>
@endif
