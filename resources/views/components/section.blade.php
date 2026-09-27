<div class="section-card {{ $class ?? '' }}">
    <div class="section-card-header">
        <div class="section-icon"><i class="fas {{ $icon }}"></i></div>
        <div class="flex-1 min-w-0">
            <h3 class="section-title">{{ $title }}</h3>
            @if(isset($subtitle) && $subtitle)
                <p class="section-subtitle">{{ $subtitle }}</p>
            @endif
        </div>
        @isset($actions)
            {{ $actions }}
        @endisset
    </div>
    <div class="card-body">{{ $slot }}</div>
</div>