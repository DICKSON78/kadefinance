@php $id = $rule?->id ?? 'new'; $was = fn (string $field, mixed $start = null) => $rule ? $rule->$field : old($field, $start); @endphp
<div class="space-y-4" x-data="{ test: @js((string) $was('test', 'lt')), outcome: @js((string) $was('outcome', 'refer')) }">
    <x-field label="What it says" :name="'name_'.$id" required hint="Shown to the officer when the rule stops a loan"><x-form.input :id="'name_'.$id" name="name" maxlength="255" :value="$was('name')" placeholder="Borrowers must be 18 or older" required /></x-field>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="When" :name="'field_'.$id" required><x-form.select :id="'field_'.$id" name="field">@foreach(\App\Services\DecisionRules::FIELDS as $value => $label)<option value="{{ $value }}" @selected($was('field') === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Test" :name="'test_'.$id" required><select id="test_{{ $id }}" name="test" x-model="test" class="kade-input">@foreach(\App\Models\DecisionRule::TESTS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></x-field>
        <div x-show="test !== 'unknown'"><x-field label="Number" :name="'value_'.$id" required><x-form.input type="number" :id="'value_'.$id" name="value" step="any" :value="$was('value')" ::disabled="test === 'unknown'" ::required="test !== 'unknown'" /></x-field></div>
        <x-field label="Then" :name="'outcome_'.$id" required><select id="outcome_{{ $id }}" name="outcome" x-model="outcome" class="kade-input">@foreach(\App\Models\DecisionRule::OUTCOMES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></x-field>
        <div x-show="outcome === 'points'"><x-field label="Points, below zero to take away" :name="'points_'.$id" required><x-form.input type="number" :id="'points_'.$id" name="points" min="-100" max="100" :value="$was('points')" ::disabled="outcome !== 'points'" ::required="outcome === 'points'" /></x-field></div>
        <x-field label="For" :name="'product_'.$id"><x-form.select :id="'product_'.$id" name="product_id"><option value="">Every product</option>@foreach($products as $one)<option value="{{ $one->id }}" @selected($was('product_id') == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>
    </div>
</div>
