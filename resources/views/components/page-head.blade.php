<div class="page-header">
    <div class="page-header-left">
        @if(($back ?? false) || (isset($backUrl) && $backUrl))
            <a href="{{ $backUrl ?? '#' }}" class="page-header-back" aria-label="Back">
                <i class="fas fa-arrow-left"></i>
            </a>
        @endif
        <div class="page-header-icon {{ ($iconTone ?? 'brand') === 'gold' ? 'page-header-icon-gold' : '' }}">
            <i class="fas {{ $icon }}"></i>
        </div>
        <div>
            <h1>{!! $title !!}</h1>
            @if(isset($subtitle) && $subtitle)
                <p class="subtitle">{!! $subtitle !!}</p>
            @endif
        </div>
    </div>
    <div class="flex items-center flex-wrap gap-2">
        {{ $actions ?? '' }}
    </div>
</div>