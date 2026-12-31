{{-- How money comes in or goes out. A bank or a phone always gives a number, and it is written down. --}}
<div x-data="{ way: 'Cash' }" class="space-y-4">
    <x-field :label="$label" :name="$id.'_method'" required><x-form.select :id="$id.'_method'" name="payment_method" x-model="way" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option>@isset($savings)<option value="Savings">{{ $savings }}</option>@endisset</x-form.select></x-field>
    <template x-if="['Bank', 'Mobile_Money'].includes(way)"><x-field label="Reference of the payment" :name="$id.'_reference'" hint="The number the bank or phone company gave it. Each can be used once" required><x-form.input :id="$id.'_reference'" name="reference" maxlength="100" required /></x-field></template>
</div>
