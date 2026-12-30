@props(['icon' => 'ph-tray', 'title' => 'Nothing here yet', 'subtitle' => null])
@php
    // A search that finds nothing is not an empty list.
    $isSearch = collect(['search', 'q'])->contains(fn (string $name) => is_string(request()->query($name)) && trim(request()->query($name)) !== '');
    [$title, $subtitle] = $isSearch ? ['Nothing found', 'Try other words.'] : [$title ?? null, $subtitle ?? null];
@endphp

<div class="kade-empty">
    <div class="kade-empty-icon"><i class="ph {{ $icon }}"></i></div>
    <h3>{{ $title }}</h3>
    @if($subtitle)
        <p>{{ $subtitle }}</p>
    @endif
    @if(isset($action))
        <div class="mt-4">{{ $action }}</div>
    @endif
</div>