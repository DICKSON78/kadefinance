{{-- $fields from App\Support\Records, $record the values to show, $prefix keeps ids apart when a page has two forms --}}
<div class="grid sm:grid-cols-2 gap-4">
    @foreach($fields as $name => $field)
        @php
            $type = $field['type'] ?? 'text';
            $id = ($prefix ?? '').$name;
            $stored = $record->getAttribute($name) ?? $field['value'] ?? null;
            $value = old($name, match (true) {
                $stored instanceof \DateTimeInterface => $stored->format(['month' => 'Y-m', 'datetime-local' => 'Y-m-d\TH:i'][$type] ?? 'Y-m-d'),
                $type === 'number' && $stored !== null => (string) (float) $stored,
                $type === 'time' => substr((string) $stored, 0, 5),
                default => $stored,
            });
            $required = in_array('required', $field['rules'], true);
        @endphp
        <div class="{{ in_array($type, ['textarea', 'checkbox'], true) || count($fields) === 1 ? 'sm:col-span-2' : '' }}">
            @if($type === 'checkbox')
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value) class="mt-0.5 rounded border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                    <span>{{ $field['label'] }}@isset($field['hint'])<span class="block text-xs text-gray-600 mt-1">{{ $field['hint'] }}</span>@endisset</span>
                </label>
                @error($name)<p class="form-error">{{ $message }}</p>@enderror
            @else
                <x-field :label="$field['label']" :name="$id" :required="$required" :hint="$field['hint'] ?? null" :error="$errors->first($name)">
                    @if(isset($field['options']))
                        <x-form.select :id="$id" :name="$name" :required="$required">
                            @foreach($field['options'] as $key => $label)<option value="{{ $key }}" @selected((string) $value === (string) $key)>{{ $label }}</option>@endforeach
                        </x-form.select>
                    @elseif($type === 'textarea')
                        <x-form.textarea :id="$id" :name="$name" rows="4" :required="$required">{{ $value }}</x-form.textarea>
                    @else
                        <x-form.input :type="$type" :id="$id" :name="$name" :value="$value" :step="$type === 'number' ? 'any' : null" :required="$required" />
                    @endif
                </x-field>
            @endif
        </div>
    @endforeach
</div>
