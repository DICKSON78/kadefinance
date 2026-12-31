{{-- One guarantor: somebody on file, or a new person registered with the application. --}}
<div class="rounded-lg border border-gray-200 p-4" x-data="{ pick: @js(old($slot) ? 'new' : (string) old($slot.'_id', $loan->{$slot.'_id'})) }">
    <label class="form-label" for="{{ $slot }}">{{ $label }}</label>
    <x-form.select id="{{ $slot }}" x-model="pick">
        <option value="">None</option>
        <option value="new">Register a new person</option>
        @foreach($guarantors as $guarantor)
            <option value="{{ $guarantor->id }}">{{ $guarantor->full_name }}, {{ $guarantor->phone }}</option>
        @endforeach
    </x-form.select>
    <input type="hidden" name="{{ $slot }}_id" :value="pick === 'new' ? '' : pick">
    @error($slot.'_id')<p class="form-error">{{ $message }}</p>@enderror
    <template x-if="pick === 'new'">
        <div class="grid sm:grid-cols-2 gap-4 mt-4">
            @foreach([
                ['first_name', 'First name', 'text', true], ['last_name', 'Last name', 'text', true], ['middle_name', 'Middle name', 'text', false],
                ['phone', 'Phone', 'tel', true], ['relationship', 'Relationship to the borrower', 'text', false], ['id_type', 'ID type', ['NIDA', 'Voter ID', 'Passport', 'Driving licence'], false],
                ['id_number', 'ID number', 'text', false], ['occupation', 'Occupation', 'text', false], ['employer', 'Employer or business', 'text', false],
                ['monthly_income', 'Monthly income (TZS)', 'number', false], ['email', 'Email', 'email', false], ['address', 'Address', 'text', false],
            ] as [$field, $text, $type, $required])
                <x-field :label="$text" :name="$slot.'_'.$field" :required="$required" :error="$errors->first($slot.'.'.$field)">
                    @if(is_array($type))
                        <x-form.select id="{{ $slot }}_{{ $field }}" name="{{ $slot }}[{{ $field }}]"><option value="">Choose</option>@foreach($type as $option)<option @selected(old("$slot.$field") === $option)>{{ $option }}</option>@endforeach</x-form.select>
                    @else
                        <x-form.input :type="$type" id="{{ $slot }}_{{ $field }}" name="{{ $slot }}[{{ $field }}]" :value="old($slot.'.'.$field)" :required="$required" />
                    @endif
                </x-field>
            @endforeach
            <x-photo-field name="{{ $slot }}[photo]" label="Passport photo" class="sm:col-span-2" />
            <x-paper-field name="{{ $slot }}[papers][id_front]" label="ID card, front" />
            <x-paper-field name="{{ $slot }}[papers][id_back]" label="ID card, back" />
        </div>
    </template>
</div>
