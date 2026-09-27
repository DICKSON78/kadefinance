<div class="stat-card">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="stat-label">{{ $label }}</p>
            <p class="stat-value {{ $tone ?? '' }}">{{ $value }}</p>
            @if(isset($hint2) && $hint2)
                <p class="stat-hint">{{ $hint2 }}</p>
            @endif
        </div>
        <div class="stat-icon stat-icon-{{ $tone ?? 'brand' }}">
            <i class="fas {{ $icon }}"></i>
        </div>
    </div>
</div>