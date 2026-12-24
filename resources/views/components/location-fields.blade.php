@props(['record' => null, 'required' => []])
{{-- Region, district, ward and street, each list filled from the choice before it. Takes the place of four fields in a form grid. --}}
@php
    use App\Support\Locations;

    $values = $options = [];
    foreach (Locations::LEVELS as $level => $about) {
        $values[$level] = (string) (old($level.'_id', $record?->{$level.'_id'}) ?? '');
        $parent = Locations::parent($level);
        $options[$level] = Locations::options($level, $parent ? (int) $values[$parent] : null, (int) $values[$level]);
    }
@endphp
<div class="contents" x-data="locationFields(@js($options), @js($values), @js(url('/locations')))" @location-set.window="fill($event.detail)">
    @foreach(Locations::LEVELS as $level => ['label' => $label])
        <x-field :label="$label" :name="$level.'_id'" :required="in_array($level, $required, true)" :error="$errors->first($level.'_id')">
            <x-form.select :id="$level.'_id'" :name="$level.'_id'" :required="in_array($level, $required, true)" @change="choose('{{ $level }}', $event.target.value)" ::disabled="options.{{ $level }}.length === 0">
                <option value="" x-text="placeholder('{{ $level }}')">Choose</option>
                <template x-for="item in options.{{ $level }}" :key="item.id"><option :value="item.id" :selected="String(item.id) === values.{{ $level }}" x-text="item.name"></option></template>
            </x-form.select>
        </x-field>
    @endforeach
</div>
