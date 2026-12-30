@props(['cards'])
{{-- Four figures above a list, from App\Services\ListCards. --}}
<div {{ $attributes->class('grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print') }}>
    @foreach($cards as [$icon, $label, $value, $hint])<x-stat-card :icon="$icon" :label="$label" :value="$value" :hint2="$hint" />@endforeach
</div>
