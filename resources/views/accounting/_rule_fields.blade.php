@php $key = $rule?->id ?? 'new'; @endphp
<x-field label="Name" :name="'rname_'.$key" required><x-form.input :id="'rname_'.$key" name="name" value="{{ $rule?->name }}" placeholder="e.g. Office rent" required /></x-field>
<x-field label="When to use it" :name="'rdesc_'.$key"><x-form.input :id="'rdesc_'.$key" name="description" value="{{ $rule?->description }}" maxlength="255" /></x-field>
<div class="grid sm:grid-cols-2 gap-4">
    @foreach(['debit_accounts' => 'Debit', 'credit_accounts' => 'Credit'] as $field => $label)
        <x-field :label="$label" :name="$field.'_'.$key" required hint="Choose several to pick one each time"><select id="{{ $field }}_{{ $key }}" name="{{ $field }}[]" multiple size="7" class="kade-input" required>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(in_array($account->id, $rule?->$field ?? []))>{{ $account->code }} {{ $account->name }}</option>@endforeach</select></x-field>
    @endforeach
</div>
