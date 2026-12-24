@props(['title' => 'Start something', 'items'])
{{-- Each item: [label, url, ability]. A url starting with # opens the modal of that id. --}}
@php
    $colors = ['#8FC1E3', '#F69872', '#FCC077', '#6E72A8'];
    $items = collect($items)->filter(fn ($item) => ! isset($item[2]) || Gate::allows($item[2]))->values();
@endphp
<section class="card p-5 max-lg:sm:col-span-2 no-print">
    <h2 class="font-semibold mb-3">{{ $title }}</h2>
    <ul class="space-y-2.5 text-sm">
        @foreach($items as [$label, $url])
            <li>
                <{!! str_starts_with($url, '#') ? 'button type="button" onclick="openModal(\''.e(substr($url, 1)).'\')"' : 'a href="'.e($url).'"' !!} class="flex items-center gap-3 w-full text-left hover:underline underline-offset-4">
                    <span class="dot" style="background:{{ $colors[$loop->index % 4] }}"></span><span class="flex-1">{{ $label }}</span><i class="ph ph-caret-right text-xs text-gray-400"></i>
                </{{ str_starts_with($url, '#') ? 'button' : 'a' }}>
            </li>
        @endforeach
    </ul>
</section>
