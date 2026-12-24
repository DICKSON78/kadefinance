{{-- The optional details of a guarantor, on file or still blank. --}}
<div class="grid sm:grid-cols-2 gap-4">
    @foreach([
        ['relationship', 'Usual relationship', 'text'], ['occupation', 'Occupation', 'text'], ['employer', 'Employer or business', 'text'],
        ['monthly_income', 'Monthly income (TZS)', 'number'], ['email', 'Email', 'email'], ['address', 'Address', 'text'],
    ] as [$field, $label, $type])
        @continue(in_array($field, $skip ?? [], true))
        <x-field :label="$label" :name="$field"><x-form.input :type="$type" :name="$field" :value="$guarantor?->$field" /></x-field>
    @endforeach
</div>
