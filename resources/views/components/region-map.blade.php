@props(['rows', 'measures', 'link'])
{{--
    The regions of Tanzania, coloured where there is a branch, with the figure written on them.
    rows: region rows with the measures; measures: key => label; link: where a region leads, given its name.
--}}
@php
    $map = json_decode(file_get_contents(resource_path('data/tanzania-regions.json')), true);
    $colors = ['#8FC1E3', '#F69872', '#FCC077', '#A6A9CF'];
    $rows = collect($rows)->whereNotNull('name')->keyBy('name');
    $texts = $rows->map(fn ($row) => collect($measures)->map(fn ($label, $key) => match (true) {
        in_array($key, ['branches', 'borrowers'], true) => number_format($row[$key]),
        $key === 'par' => $row[$key] === null ? '—' : $row[$key].'%',
        default => \App\Support\Money::short($row[$key]),
    }));
@endphp
<div x-data="{ measure: '{{ array_key_first($measures) }}', texts: @js($texts), labels: @js($measures), over: '' }">
    <label class="form-label" for="map-measure">Show on the map</label>
    <x-form.select id="map-measure" x-model="measure">
        @foreach($measures as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
    </x-form.select>

    <svg viewBox="-4 -4 {{ $map['width'] + 8 }} {{ $map['height'] + 8 }}" class="region-map" role="group" aria-label="Map of the branches by region">
        @foreach($map['regions'] as $name => $region)
            @if($rows->has($name))
                <a href="{{ $link($name) }}" aria-label="{{ $name }}" @mouseenter="over = '{{ $name }}'" @mouseleave="over = ''" @focus="over = '{{ $name }}'" @blur="over = ''">
                    <path d="{{ $region['path'] }}" fill="{{ $colors[$region['color']] }}" />
                </a>
            @else
                <path d="{{ $region['path'] }}" fill="#E3E6F0"><title>{{ $name }}: no branch</title></path>
            @endif
        @endforeach
        {{-- Small islands have no room for text; the list below has them. --}}
        @foreach($rows as $name => $row)
            @if(($map['regions'][$name]['size'] ?? 0) > 250)
                <text x="{{ $map['regions'][$name]['x'] }}" y="{{ $map['regions'][$name]['y'] }}" aria-hidden="true">{{ $name }}<tspan x="{{ $map['regions'][$name]['x'] }}" dy="15" x-text="texts['{{ $name }}'][measure]">{{ $texts[$name]->first() }}</tspan></text>
            @endif
        @endforeach
    </svg>

    <p class="h-5 text-sm font-medium" aria-live="polite" x-text="over && over + ', ' + labels[measure] + ': ' + texts[over][measure]"></p>
    <div class="flex flex-wrap gap-2 mt-2">
        @foreach($rows as $name => $row)
            <a href="{{ $link($name) }}" class="kade-chip"><span class="w-2.5 h-2.5 rounded-full" style="background:{{ $colors[$map['regions'][$name]['color'] ?? 0] }}"></span> {{ $name }}: <span x-text="texts['{{ $name }}'][measure]">{{ $texts[$name]->first() }}</span></a>
        @endforeach
        <span class="kade-chip"><span class="w-2.5 h-2.5 rounded-full bg-[#CDD2E2]"></span> Grey: no branch</span>
    </div>
    <p class="text-xs text-gray-500 mt-3">Map: <a href="https://www.geoboundaries.org" class="underline" target="_blank" rel="noopener">geoBoundaries</a> / NBS Tanzania, <a href="https://creativecommons.org/licenses/by/4.0/" class="underline" target="_blank" rel="noopener">CC BY 4.0</a>, simplified</p>
</div>
