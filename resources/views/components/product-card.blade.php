@props(['name', 'href', 'code' => null, 'icon' => 'ph-package', 'color' => '#4E5186', 'active' => true, 'rate', 'rateNote', 'terms' => [], 'usage' => null])

<article class="product-card {{ $active ? '' : 'is-inactive' }}">
    <header>
        <span class="app-mark app-mark-md" style="--c:{{ $color }}"><i class="ph-fill {{ $icon }}"></i></span>
        <div class="min-w-0 flex-1">
            <h3><a href="{{ $href }}">{{ $name }}</a></h3>
            <p>{{ $code }}</p>
        </div>
        @unless($active)
            <span class="badge badge-gray">Inactive</span>
        @endunless
    </header>
    <p class="product-rate">{{ $rate }}<span>{{ $rateNote }}</span></p>
    <dl>
        @foreach($terms as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
    <footer>
        <span>{{ $usage }}</span>
        <div class="flex">
            <a href="{{ $href }}" class="product-action" aria-label="View {{ $name }}"><i class="ph ph-eye"></i> View</a>
            {{ $actions ?? '' }}
        </div>
    </footer>
</article>
