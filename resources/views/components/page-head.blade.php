<div class="page-header">
    <div class="page-header-left">
        @if(($back ?? false) || (isset($backUrl) && $backUrl))
            <a href="{{ $backUrl ?? '#' }}" class="page-header-back" aria-label="Back">
                <i class="ph ph-arrow-left"></i>
            </a>
        @endif
        <div>
            <h1>{!! e($title, false) !!}</h1>
            @if(isset($subtitle) && $subtitle)
                <p class="subtitle">{!! e($subtitle, false) !!}</p>
            @endif
        </div>
    </div>
    <div class="flex items-center flex-wrap gap-2">
        {{ $actions ?? '' }}
    </div>
</div>
