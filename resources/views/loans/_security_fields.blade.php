@php $id = $security?->id ?? 'new'; $was = fn (string $field, mixed $value) => $security ? $security->$field : old($field, $value); @endphp
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Short name" :name="'code_'.$id" required hint="As on the exchange, e.g. CRDB"><x-form.input :id="'code_'.$id" name="code" maxlength="30" :value="$was('code', '')" required /></x-field>
    <x-field label="Kind" :name="'kind_'.$id" required><x-form.select :id="'kind_'.$id" name="kind">@foreach(\App\Models\Security::KINDS as $value => $label)<option value="{{ $value }}" @selected($was('kind', 'Shares') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
</div>
<x-field label="Full name" :name="'name_'.$id" required><x-form.input :id="'name_'.$id" name="name" maxlength="255" :value="$was('name', '')" required /></x-field>
<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Part of the price lent against (%)" :name="'lent_'.$id" required><x-form.input type="number" :id="'lent_'.$id" name="lent_share" min="1" max="100" step="any" :value="$was('lent_share', 50)" required /></x-field>
    <x-field label="A price stays good for (days)" :name="'days_'.$id" required hint="0 means it never grows old"><x-form.input type="number" :id="'days_'.$id" name="price_days" min="0" max="3650" :value="$was('price_days', 7)" required /></x-field>
</div>
