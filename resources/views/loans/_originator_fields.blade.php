@php $was = fn (string $field, mixed $start = null) => old($field, $originator?->$field ?? $start); @endphp
<x-field label="Name" name="name" required><x-form.input id="name" name="name" maxlength="255" :value="$was('name')" required /></x-field>
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Kind" name="kind" required><x-form.select id="kind" name="kind">@foreach(\App\Models\Originator::KINDS as $value => $label)<option value="{{ $value }}" @selected($was('kind', 'Agent') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Commission (% of each loan)" name="commission_pct" required><x-form.input type="number" id="commission_pct" name="commission_pct" min="0" max="50" step="any" :value="$was('commission_pct', 0)" required /></x-field>
    <x-field label="Phone" name="phone"><x-form.input id="phone" name="phone" maxlength="20" :value="$was('phone')" /></x-field>
    <x-field label="Email" name="email"><x-form.input type="email" id="email" name="email" maxlength="255" :value="$was('email')" /></x-field>
</div>
