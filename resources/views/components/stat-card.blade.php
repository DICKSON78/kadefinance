@props(['label', 'value', 'hint2' => null, 'href' => null, 'icon' => null, 'tone' => null])
{{-- The colour follows the card's place in its row (see .stat-card in app.css). --}}
<{{ $href ? 'a' : 'div' }} class="kpi stat-card" @if($href) href="{{ $href }}" @endif>
    <p class="kpi-label"><i class="ph-fill {{ $icon ?? 'ph-chart-bar' }}"></i><span>{{ $label }}</span></p>
    <div>
        <p class="kpi-value" style="--len:{{ max(10, mb_strlen((string) $value)) }}">{{ $value }}</p>
        @if($hint2)
            <p class="kpi-hint">{{ $hint2 }}</p>
        @endif
    </div>
</{{ $href ? 'a' : 'div' }}>
