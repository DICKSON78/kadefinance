@props(['title', 'rows'])
{{-- Rows of [icon, colour, value, label]. --}}
<section class="card p-4">
    <h2 class="font-semibold mb-3">{{ $title }}</h2>
    <div class="space-y-2">
        @foreach($rows as [$icon, $color, $value, $label])
            <div class="flex items-stretch gap-2">
                <span class="app-mark app-mark-md !h-auto" style="--c:{{ $color }}"><i class="ph-fill {{ $icon }}"></i></span>
                <div class="soft-row flex-1 min-w-0"><span class="min-w-0"><span class="block text-lg leading-tight">{{ $value }}</span><span class="block text-xs font-normal text-gray-500">{{ $label }}</span></span></div>
            </div>
        @endforeach
    </div>
</section>
