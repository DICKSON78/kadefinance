{{-- $fields of App\Support\HiringRules, $prefix keeps ids apart. --}}
<div class="grid sm:grid-cols-2 gap-4">
    @foreach($fields as $name => $field)
        @php $must = in_array('required', $field['rules'], true); $kind = $field['type'] ?? 'text'; @endphp
        <div class="{{ $kind === 'textarea' || $loop->first && count($fields) > 5 ? 'sm:col-span-2' : '' }}"><x-field :label="$field['label']" :name="$prefix.'_'.$name" :required="$must" :error="$errors->first($name)">
            @if(isset($field['options']))<x-form.select :id="$prefix.'_'.$name" :name="$name" :required="$must"><option value="">Choose</option>@foreach($field['options'] as $value => $label)<option value="{{ $value }}" @selected(old($name) == $value)>{{ $label }}</option>@endforeach</x-form.select>
            @elseif($kind === 'textarea')<x-form.textarea :id="$prefix.'_'.$name" :name="$name" rows="4">{{ old($name) }}</x-form.textarea>
            @else<x-form.input :type="$kind" :id="$prefix.'_'.$name" :name="$name" :value="old($name, $name === 'places' ? 1 : '')" :required="$must" />@endif
        </x-field></div>
    @endforeach
</div>
