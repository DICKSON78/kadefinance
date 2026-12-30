@props(['institution' => null, 'lines' => []])
{{-- Who gives the paper: its own logo when it has one, else FedhaDesk; then its name and contacts. --}}
@php
    $logo = $institution ? \App\Support\Pictures::data(\App\Services\Stamp::letterhead((int) $institution->id)['logo']) : null;
    $lines = array_filter([$institution?->address, implode(' · ', array_filter([$institution?->phone, $institution?->email])), ...$lines]);
@endphp
@if($logo)<img class="logo" src="{{ $logo }}" alt="">
@else<table class="mark"><tr><td><img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('images/app/icon-192.png'))) }}" alt=""></td><td class="mark-name">FedhaDesk</td></tr></table>@endif
<h2 class="co">{{ $institution?->name ?? 'FedhaDesk' }}</h2>
@if($lines)<p>{!! implode('<br>', array_map(e(...), $lines)) !!}</p>@endif
