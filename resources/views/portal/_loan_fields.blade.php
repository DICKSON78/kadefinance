@php $facts = $products->mapWithKeys(fn ($one) => [$one->id => ['min' => (float) $one->min_amount, 'max' => (float) $one->max_amount, 'unit' => __($one->duration_unit === 'weeks' ? 'weeks' : 'months'), 'from' => max(1, (int) $one->min_duration), 'to' => (int) $one->max_duration]]); @endphp
<div class="space-y-4" x-data="{ all: @js($facts), one: @js((string) old('product_id', '')), get product() { return this.all[this.one] } }">
    <x-field :label="__('Which loan')" name="product_id" :required="$must"><x-form.select id="product_id" name="product_id" x-model="one" :required="$must"><option value="">{{ $must ? __('Choose') : __('I do not know yet') }}</option>@foreach($products as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach</x-form.select></x-field>
    <p class="text-sm text-gray-600" x-show="product && product.max > 0" x-text="product ? 'TZS ' + product.min.toLocaleString() + ' - ' + product.max.toLocaleString() + ', ' + product.from + ' - ' + product.to + ' ' + product.unit : ''"></p>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field :label="__('How much (TZS)')" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1000" step="any" inputmode="numeric" :value="old('amount')" required /></x-field>
        <x-field :label="__('How many installments')" name="tenor" :required="$must"><x-form.input type="number" id="tenor" name="tenor" min="1" max="600" inputmode="numeric" :value="old('tenor')" :required="$must" /></x-field>
    </div>
    <x-field :label="__('What it is for')" name="purpose" :required="$must"><x-form.input id="purpose" name="purpose" maxlength="255" :value="old('purpose')" :required="$must" /></x-field>
</div>
