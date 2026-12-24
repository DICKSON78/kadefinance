@props(['title', 'value', 'caption' => null, 'href' => null])
<{{ $href ? 'a' : 'section' }} class="card p-5 block" @if($href) href="{{ $href }}" @endif>
    <h2 class="font-semibold">{{ $title }}</h2>
    <p class="text-4xl font-medium tracking-tight mt-4">{{ $value }}</p>
    @if($caption)
        <p class="text-sm text-gray-500 mt-1">{{ $caption }}</p>
    @endif
</{{ $href ? 'a' : 'section' }}>
