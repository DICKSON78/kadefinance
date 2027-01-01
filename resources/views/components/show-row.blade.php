<div class="show-row">
    <div class="show-row-icon show-row-icon-{{ $tone ?? 'brand' }}">
        @isset($flag)<x-flag :currency="$flag" />@else<i class="ph {{ $icon }}"></i>@endisset
    </div>
    <div class="show-row-text">
        <p class="show-row-label">{{ $label }}</p>
        <p class="show-row-value">{!! e($value, false) !!}</p>
        {{ $slot }}
    </div>
</div>