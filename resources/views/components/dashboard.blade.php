@props(['title' => 'Overview', 'subtitle' => null, 'level' => 'h1'])
{{-- The one layout every dashboard uses: headline figures, content, and a rail on the right. --}}
<div class="grid xl:grid-cols-[minmax(0,1fr)_18rem] gap-4 items-start">
    <div class="space-y-4 min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <{{ $level }} class="text-lg font-semibold">{{ $title }}</{{ $level }}>
                @if($subtitle)
                    <p class="text-sm text-gray-500">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2 no-print">{{ $actions }}</div>
            @endisset
        </div>
        {{ $banner ?? '' }}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">{{ $figures }}</div>
        {{ $slot }}
    </div>
    <aside class="grid sm:grid-cols-2 xl:grid-cols-1 gap-4">{{ $rail }}</aside>
</div>
