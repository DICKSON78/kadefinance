@extends('layouts.app')

@section('title', ($customer->exists ? 'Edit '.$customer->name : 'New customer').' - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Customer;
    $back = $customer->exists ? route('ins.customers.show', $customer) : route('ins.customers.index');
    $value = fn (string $field) => old($field, $customer->{$field});
@endphp
<x-page-head :title="$customer->exists ? 'Edit '.e($customer->name) : 'New customer'" :backUrl="$back" />

<form method="POST" action="{{ $customer->exists ? route('ins.customers.update', $customer) : route('ins.customers.store') }}" class="space-y-4" x-data="{ kind: @js($value('kind')) }">
    @csrf
    @if($customer->exists) @method('PUT') @endif
    <x-section icon="ph-identification-card" title="Who they are">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-field label="Kind" name="kind" required :error="$errors->first('kind')"><x-form.select id="kind" name="kind" x-model="kind" required><option value="Individual">Person</option><option value="Company">Company</option></x-form.select></x-field>
            <x-field label="Full name" name="name" required :error="$errors->first('name')"><x-form.input id="name" name="name" :value="$value('name')" required /></x-field>
            <div x-show="kind === 'Individual'"><x-field label="Gender" name="gender" required :error="$errors->first('gender')"><x-form.select id="gender" name="gender" ::disabled="kind !== 'Individual'"><option value="">Choose</option>@foreach(['Female', 'Male'] as $gender)<option @selected($value('gender') === $gender)>{{ $gender }}</option>@endforeach</x-form.select></x-field></div>
            <div x-show="kind === 'Individual'"><x-field label="Date of birth" name="date_of_birth" :error="$errors->first('date_of_birth')"><x-form.input type="date" id="date_of_birth" name="date_of_birth" max="{{ today()->toDateString() }}" :value="old('date_of_birth', $customer->date_of_birth?->toDateString())" ::disabled="kind !== 'Individual'" /></x-field></div>
            <div x-show="kind === 'Company'"><x-field label="Contact person" name="contact_person" :error="$errors->first('contact_person')"><x-form.input id="contact_person" name="contact_person" :value="$value('contact_person')" ::disabled="kind !== 'Company'" /></x-field></div>
            <x-field label="Identity document" name="id_type" :error="$errors->first('id_type')"><x-form.select id="id_type" name="id_type"><option value="">Choose</option>@foreach(Customer::ID_TYPES as $type)<option @selected($value('id_type') === $type)>{{ $type }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Document number" name="id_no" :error="$errors->first('id_no')"><x-form.input id="id_no" name="id_no" :value="$value('id_no')" /></x-field>
            <x-field label="TIN" name="tin_no" :error="$errors->first('tin_no')"><x-form.input id="tin_no" name="tin_no" :value="$value('tin_no')" /></x-field>
            <x-field label="Work or business" name="occupation" :error="$errors->first('occupation')"><x-form.input id="occupation" name="occupation" :value="$value('occupation')" /></x-field>
        </div>
    </x-section>
    <x-section icon="ph-map-pin" title="How to reach them">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-field label="Phone" name="phone" required :error="$errors->first('phone')"><x-form.input type="tel" id="phone" name="phone" :value="$value('phone')" placeholder="+255 700 000 000" required /></x-field>
            <x-field label="Email" name="email" :error="$errors->first('email')"><x-form.input type="email" id="email" name="email" :value="$value('email')" /></x-field>
            <x-field label="Branch" name="branch_id" :error="$errors->first('branch_id')"><x-form.select id="branch_id" name="branch_id"><option value="">None</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) $value('branch_id') === $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
            <x-location-fields :record="$customer" :required="['region', 'district']" />
            <x-field label="House or postal address" name="address" :error="$errors->first('address')"><x-form.input id="address" name="address" :value="$value('address')" /></x-field>
        </div>
    </x-section>
    <div class="flex justify-end gap-3"><a href="{{ $back }}" class="kade-btn kade-btn-outline">Cancel</a><button type="submit" class="kade-btn kade-btn-primary">Save customer</button></div>
</form>
@endsection
