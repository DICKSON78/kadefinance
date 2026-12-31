{{-- A guarantor, new or on file: who they are, how to reach them, their card, their work. $modal is the window it stands in. --}}
@php
    $isBack = old('_modal') === $modal;
    $value = fn (string $field) => $isBack ? old($field) : $guarantor?->$field;
    $wrong = fn (string $field) => $isBack ? $errors->first($field) : null;
    $paper = fn (string $type) => $guarantor?->documents->firstWhere('type', $type);
@endphp
<form action="{{ $guarantor ? route('clients.guarantors.update', $guarantor) : route('clients.guarantors.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @if($guarantor) @method('PUT') @endif
    <input type="hidden" name="_modal" value="{{ $modal }}">
    <fieldset class="form-part">
        <legend><i class="ph ph-user"></i> Who they are</legend>
        <x-photo-field name="photo" label="Passport photo" :url="$guarantor?->photoUrl()" class="mb-4" />
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field label="First name" name="first_name" required :error="$wrong('first_name')"><x-form.input type="text" name="first_name" :value="$value('first_name')" required /></x-field>
            <x-field label="Middle name" name="middle_name" :error="$wrong('middle_name')"><x-form.input type="text" name="middle_name" :value="$value('middle_name')" /></x-field>
            <x-field label="Last name" name="last_name" required :error="$wrong('last_name')"><x-form.input type="text" name="last_name" :value="$value('last_name')" required /></x-field>
        </div>
    </fieldset>
    <fieldset class="form-part">
        <legend><i class="ph ph-phone"></i> How to reach them</legend>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field label="Phone" name="phone" required :error="$wrong('phone')"><x-form.input type="tel" name="phone" :value="$value('phone')" required /></x-field>
            <x-field label="Email" name="email" :error="$wrong('email')"><x-form.input type="email" name="email" :value="$value('email')" /></x-field>
            <x-field label="Address" name="address" :error="$wrong('address')"><x-form.input type="text" name="address" :value="$value('address')" /></x-field>
        </div>
    </fieldset>
    <fieldset class="form-part">
        <legend><i class="ph ph-identification-card"></i> Identity card</legend>
        <div class="grid sm:grid-cols-3 gap-4 items-start">
            <div class="space-y-4">
                <x-field label="Kind of ID" name="id_type" :error="$wrong('id_type')"><x-form.select name="id_type">
                    <option value="">Choose</option>
                    @foreach(collect(['NIDA', 'TIN', 'Passport', 'Driving License'])->push($guarantor?->id_type)->filter()->unique() as $type)<option value="{{ $type }}" @selected($value('id_type') === $type)>{{ $type }}</option>@endforeach
                </x-form.select></x-field>
                <x-field label="Number" name="id_number" :error="$wrong('id_number')"><x-form.input type="text" name="id_number" :value="$value('id_number')" /></x-field>
            </div>
            <x-paper-field name="papers[id_front]" label="Front" :document="$paper('ID card, front')" />
            <x-paper-field name="papers[id_back]" label="Back" :document="$paper('ID card, back')" />
        </div>
    </fieldset>
    <fieldset class="form-part">
        <legend><i class="ph ph-briefcase"></i> Work and relationship</legend>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-field label="Usual relationship" name="relationship" :error="$wrong('relationship')"><x-form.input type="text" name="relationship" :value="$value('relationship')" placeholder="Sister, colleague" /></x-field>
            <x-field label="Occupation" name="occupation" :error="$wrong('occupation')"><x-form.input type="text" name="occupation" :value="$value('occupation')" /></x-field>
            <x-field label="Employer or business" name="employer" :error="$wrong('employer')"><x-form.input type="text" name="employer" :value="$value('employer')" /></x-field>
            <x-field label="Monthly income (TZS)" name="monthly_income" :error="$wrong('monthly_income')"><x-form.input type="number" name="monthly_income" min="0" step="any" :value="$value('monthly_income')" /></x-field>
        </div>
    </fieldset>
    <div class="form-bar">
        @if($guarantor)<label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($isBack ? old('is_active') : $guarantor->is_active)> Can stand for new loans</label>@else<span></span>@endif
        <div class="flex gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('{{ $modal }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> {{ $guarantor ? 'Save changes' : 'Save guarantor' }}</button></div>
    </div>
</form>
