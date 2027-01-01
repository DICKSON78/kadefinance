@extends('layouts.app')

@section('title', ($policy->exists ? 'Edit '.$policy->quote_no : 'New quotation').' - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    $back = $policy->exists ? route('ins.policies.show', $policy) : route('ins.quotes');
    $value = fn (string $field) => old($field, $policy->{$field});
    $catalogue = $products->mapWithKeys(fn ($product) => [$product->id => [
        'rate' => (float) $product->rate, 'min' => (float) $product->min_premium, 'months' => $product->period_months, 'vat' => (float) $product->vat_rate, 'levy' => (float) $product->levy_rate, 'stamp' => (float) $product->stamp_duty,
        'limit' => $product->authority_limit === null ? null : (float) $product->authority_limit, 'life' => $product->isLife(), 'motor' => $product->isMotor(), 'item' => Product::ITEMS[$product->class] ?? ['Property or item', 'Address, serial or registration number'],
    ]]);
    $items = old('items', $policy->exists ? $policy->items->map(fn ($item) => ['description' => $item->description, 'identifier' => $item->identifier, 'sum_insured' => (float) $item->sum_insured, 'rate' => (float) $item->rate, 'chassis' => $item->chassis, 'make' => $item->make, 'model' => $item->model, 'made_in' => $item->made_in])->all() : [['description' => '', 'identifier' => '', 'sum_insured' => '', 'rate' => '', 'chassis' => '', 'make' => '', 'model' => '', 'made_in' => '']]);
    $people = old('beneficiaries', $policy->exists ? $policy->beneficiaries->map(fn ($person) => ['name' => $person->name, 'relationship' => $person->relationship, 'phone' => $person->phone, 'share' => (float) $person->share])->all() : []);
@endphp
<x-page-head :title="$policy->exists ? 'Edit '.$policy->quote_no : 'New quotation'" :backUrl="$back" />

<form method="POST" action="{{ $policy->exists ? route('ins.policies.update', $policy) : route('ins.policies.store') }}" class="grid xl:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start"
    x-data="quoteForm(@js($catalogue), @js((string) $value('product_id')), @js(array_values($items)), @js(array_values($people ?: [])), @js((int) $value('months')), @js((int) $value('instalments')), @js((string) $value('fac_reinsurer_id')))">
    @csrf
    @if($policy->exists) @method('PUT') @endif
    <x-steps top save="Save quotation" :drafts="! $policy->exists" :filled="$policy->exists">
        <x-section icon="ph-user" title="Customer and cover">
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <x-field label="Customer" name="customer_id" required>
                    <x-form.select id="customer_id" name="customer_id" required><option value="">Choose</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" @selected((int) $value('customer_id') === $customer->id)>{{ $customer->name }} ({{ $customer->customer_no }})</option>@endforeach</x-form.select>
                    <a href="{{ route('ins.customers.create') }}" class="text-sm underline mt-1.5 inline-block">Add a new customer</a>
                </x-field>
                <x-field label="Product" name="product_id" required><x-form.select id="product_id" name="product_id" x-model="productId" @change="useRate()" required><option value="">Choose</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</x-form.select></x-field>
                <x-field label="Sold by" name="intermediary_id"><x-form.select id="intermediary_id" name="intermediary_id"><option value="">The company itself</option>@foreach($intermediaries as $one)<option value="{{ $one->id }}" @selected((int) $value('intermediary_id') === $one->id)>{{ $one->name }} ({{ $one->kind }}{{ $one->licenceExpired() ? ', licence expired' : '' }})</option>@endforeach</x-form.select></x-field>
                <x-field label="Cover starts" name="starts_on" required><x-form.input type="date" id="starts_on" name="starts_on" min="{{ today()->subDays(30)->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" :value="old('starts_on', $policy->starts_on?->toDateString())" required /></x-field>
                <x-field label="Months of cover" name="months" required><x-form.input type="number" id="months" name="months" min="1" max="120" x-model.number="months" required /></x-field>
                <x-field label="Paid in" name="instalments" required><x-form.select id="instalments" name="instalments" x-model.number="instalments" required><option value="1">One payment</option>@foreach(range(2, 12) as $number)<option value="{{ $number }}">{{ $number }} monthly payments</option>@endforeach</x-form.select></x-field>
                <x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">None</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) $value('branch_id') === $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
            </div>
        </x-section>

        <x-section icon="ph-list-checks" title="What is insured">
            <x-slot:actions><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="addItem()"><i class="ph ph-plus"></i> Add another</button></x-slot:actions>
            <div class="space-y-4">
                <template x-for="(item, index) in items" :key="index">
                    <div :class="product?.motor && index > 0 && 'border-t border-gray-100 pt-4'"><div class="grid sm:grid-cols-2 lg:grid-cols-[1.4fr_1.2fr_1fr_.7fr_auto] gap-3 items-end">
                        <label class="block"><span class="form-label" x-text="product?.item[0] ?? 'Item'"></span><x-form.input ::name="`items[${index}][description]`" x-model="item.description" maxlength="255" required /></label>
                        <label class="block"><span class="form-label" x-text="product?.item[1] ?? 'Number'"></span><x-form.input ::name="`items[${index}][identifier]`" x-model="item.identifier" maxlength="120" /></label>
                        <label class="block"><span class="form-label">Sum insured (TZS)</span><x-form.input type="number" ::name="`items[${index}][sum_insured]`" x-model="item.sum_insured" min="1" step="0.01" required /></label>
                        <label class="block"><span class="form-label">Rate (%)</span><x-form.input type="number" ::name="`items[${index}][rate]`" x-model="item.rate" min="0.0001" max="100" step="0.0001" required /></label>
                        <button type="button" class="kade-icon-btn kade-icon-btn-red mb-0.5" aria-label="Remove this item" x-show="items.length > 1" @click="items.splice(index, 1)"><i class="ph ph-trash"></i></button>
                    </div>
                    <template x-if="product?.motor"><div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-3">
                        <label class="block"><span class="form-label">Chassis number</span><x-form.input ::name="`items[${index}][chassis]`" x-model="item.chassis" maxlength="40" /></label>
                        <label class="block"><span class="form-label">Make</span><x-form.input ::name="`items[${index}][make]`" x-model="item.make" maxlength="60" placeholder="Toyota" /></label>
                        <label class="block"><span class="form-label">Model</span><x-form.input ::name="`items[${index}][model]`" x-model="item.model" maxlength="60" placeholder="Hilux" /></label>
                        <label class="block"><span class="form-label">Year made</span><x-form.input type="number" ::name="`items[${index}][made_in]`" x-model="item.made_in" min="1950" max="{{ today()->year + 1 }}" /></label>
                    </div></template></div>
                </template>
            </div>
        </x-section>

        <template x-if="product?.life">
            <x-section icon="ph-users" title="Beneficiaries" subtitle="Who is paid when the insured person dies. The shares must add up to 100%.">
                <x-slot:actions><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="people.push({ name: '', relationship: '', phone: '', share: '' })"><i class="ph ph-plus"></i> Add another</button></x-slot:actions>
                <div class="space-y-4">
                    <template x-for="(person, index) in people" :key="index">
                        <div class="grid sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_.7fr_auto] gap-3 items-end">
                            <label class="block"><span class="form-label">Full name</span><x-form.input ::name="`beneficiaries[${index}][name]`" x-model="person.name" required /></label>
                            <label class="block"><span class="form-label">Relationship</span><x-form.input ::name="`beneficiaries[${index}][relationship]`" x-model="person.relationship" maxlength="60" required /></label>
                            <label class="block"><span class="form-label">Phone</span><x-form.input type="tel" ::name="`beneficiaries[${index}][phone]`" x-model="person.phone" maxlength="40" /></label>
                            <label class="block"><span class="form-label">Share (%)</span><x-form.input type="number" ::name="`beneficiaries[${index}][share]`" x-model="person.share" min="0.01" max="100" step="0.01" required /></label>
                            <button type="button" class="kade-icon-btn kade-icon-btn-red mb-0.5" aria-label="Remove this person" x-show="people.length > 1" @click="people.splice(index, 1)"><i class="ph ph-trash"></i></button>
                        </div>
                    </template>
                </div>
            </x-section>
        </template>

        <x-section icon="ph-share-network" title="Facultative reinsurance" subtitle="Only when a reinsurer takes part of this one policy. Treaties are applied by themselves.">
            <div class="grid sm:grid-cols-3 gap-4">
                <x-field label="Reinsurer" name="fac_reinsurer_id"><x-form.select id="fac_reinsurer_id" name="fac_reinsurer_id" x-model="reinsurer"><option value="">None</option>@foreach($reinsurers as $reinsurer)<option value="{{ $reinsurer->id }}">{{ $reinsurer->name }}</option>@endforeach</x-form.select></x-field>
                <div x-show="reinsurer"><x-field label="Its share (%)" name="fac_rate"><x-form.input type="number" id="fac_rate" name="fac_rate" min="0.01" max="100" step="0.0001" :value="$value('fac_rate') > 0 ? (float) $value('fac_rate') : ''" ::disabled="! reinsurer" ::required="!! reinsurer" /></x-field></div>
                <div x-show="reinsurer"><x-field label="Commission it gives (%)" name="fac_commission_rate"><x-form.input type="number" id="fac_commission_rate" name="fac_commission_rate" min="0" max="100" step="0.0001" :value="(float) $value('fac_commission_rate')" ::disabled="! reinsurer" /></x-field></div>
            </div>
        </x-section>

        <x-section icon="ph-note" title="Notes"><x-form.textarea name="notes" rows="3" maxlength="1000" aria-label="Notes">{{ $value('notes') }}</x-form.textarea></x-section>
    </x-steps>

    <aside class="card p-5 xl:sticky xl:top-20" aria-live="polite">
        <h2 class="font-semibold">Premium</h2>
        <p class="text-3xl font-medium tracking-tight mt-2" x-text="`TZS ${money(total)}`"></p>
        <p class="text-sm text-gray-500" x-text="instalments > 1 ? `${instalments} payments of about TZS ${money(total / instalments)}` : 'One payment'"></p>
        <dl class="mt-4 space-y-2 text-sm border-t border-gray-100 pt-4">
            <div class="flex justify-between"><dt class="text-gray-600">Sum insured</dt><dd class="tabular-nums" x-text="money(sum)"></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">Premium</dt><dd class="tabular-nums" x-text="money(premium)"></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">VAT</dt><dd class="tabular-nums" x-text="money(vat)"></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">Levy and stamp duty</dt><dd class="tabular-nums" x-text="money(levy + (product?.stamp ?? 0))"></dd></div>
        </dl>
        <p class="notice notice-info mt-4 !text-sm" x-show="needsDirector" x-cloak>A director has to approve this: the sum insured is above the limit or a rate is below the product rate.</p>
    </aside>
</form>
@endsection
