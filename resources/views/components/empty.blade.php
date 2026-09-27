@props(['icon' => 'fa-inbox', 'title' => 'Nothing here yet', 'subtitle' => null])

<div class="kade-empty">
    <div class="kade-empty-icon"><i class="fas {{ $icon }}"></i></div>
    <h3>{{ $title }}</h3>
    @if($subtitle)
        <p>{{ $subtitle }}</p>
    @endif
    @if(isset($action))
        <div class="mt-4">{{ $action }}</div>
    @endif
</div>