@props(['title', 'count' => null, 'subtitle' => null, 'footer' => null, 'bodyClass' => null, 'rows' => null])

<div class="card">
    @if($title)
        <div class="card-header">
            <div>
                <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                    {{ $title }}
                    @if($count !== null)
                        <span class="badge badge-brand">{{ $count }}</span>
                    @endif
                </h3>
                @if($subtitle)
                    <p class="text-xs text-gray-500 mt-0.5">{{ $subtitle }}</p>
                @endif
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                {{ $actions ?? '' }}
            </div>
        </div>
    @endif
    <x-list-tools :rows="$rows" />
    <div class="overflow-x-auto {{ $bodyClass ?? '' }}">
        {{ $slot }}
    </div>
    @if($footer)
        {{ $footer }}
    @endif
</div>