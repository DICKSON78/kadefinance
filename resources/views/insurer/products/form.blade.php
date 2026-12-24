@extends('layouts.app')

@section('title', ($product->exists ? 'Edit '.$product->name : 'New insurance product').' - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    $back = $product->exists ? route('ins.products.show', $product) : route('ins.products.index');
    $number = fn (string $field, $default = 0) => old($field, $product->{$field} === null ? $default : (float) $product->{$field});
@endphp
<x-page-head :title="$product->exists ? 'Edit '.e($product->name) : 'New insurance product'" :backUrl="$back" />

<form method="POST" action="{{ $product->exists ? route('ins.products.update', $product) : route('ins.products.store') }}" class="space-y-4">
    @csrf
    @if($product->exists) @method('PUT') @endif
    <x-section icon="ph-tag" title="Product">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-field label="Name" name="name" required :error="$errors->first('name')"><x-form.input id="name" name="name" :value="old('name', $product->name)" placeholder="Motor Comprehensive" required /></x-field>
            <x-field label="Code" name="code" required :error="$errors->first('code')"><x-form.input id="code" name="code" maxlength="20" :value="old('code', $product->code)" placeholder="MOT-C" required /></x-field>
            <x-field label="Class of business" name="class" required :error="$errors->first('class')"><x-form.select id="class" name="class" required>@foreach(Product::CLASSES as $class => $icon)<option @selected(old('class', $product->class) === $class)>{{ $class }}</option>@endforeach</x-form.select></x-field>
        </div>
    </x-section>
    <x-section icon="ph-money" title="Price">
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-field label="Rate (% of sum insured)" name="rate" required :error="$errors->first('rate')" hint="A lower rate on a quotation goes to a director"><x-form.input type="number" id="rate" name="rate" min="0.0001" max="100" step="0.0001" :value="$number('rate', '')" required /></x-field>
            <x-field label="For how many months" name="period_months" required :error="$errors->first('period_months')"><x-form.input type="number" id="period_months" name="period_months" min="1" max="120" :value="$number('period_months', 12)" required /></x-field>
            <x-field label="Lowest premium (TZS)" name="min_premium" required :error="$errors->first('min_premium')"><x-form.input type="number" id="min_premium" name="min_premium" min="0" step="0.01" :value="$number('min_premium')" required /></x-field>
            <x-field label="Commission (%)" name="commission_rate" required :error="$errors->first('commission_rate')"><x-form.input type="number" id="commission_rate" name="commission_rate" min="0" max="100" step="0.0001" :value="$number('commission_rate')" required /></x-field>
        </div>
    </x-section>
    <x-section icon="ph-receipt" title="Taxes on premium" subtitle="Enter the rates that apply to this product today">
        <div class="grid sm:grid-cols-3 gap-4">
            <x-field label="VAT (%)" name="vat_rate" required :error="$errors->first('vat_rate')" hint="0 when the cover is exempt"><x-form.input type="number" id="vat_rate" name="vat_rate" min="0" max="100" step="0.0001" :value="$number('vat_rate')" required /></x-field>
            <x-field label="Insurance levy (%)" name="levy_rate" required :error="$errors->first('levy_rate')"><x-form.input type="number" id="levy_rate" name="levy_rate" min="0" max="100" step="0.0001" :value="$number('levy_rate')" required /></x-field>
            <x-field label="Stamp duty per policy (TZS)" name="stamp_duty" required :error="$errors->first('stamp_duty')"><x-form.input type="number" id="stamp_duty" name="stamp_duty" min="0" step="0.01" :value="$number('stamp_duty')" required /></x-field>
        </div>
    </x-section>
    <x-section icon="ph-scales" title="Risk">
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Highest sum insured an underwriter accepts alone (TZS)" name="authority_limit" :error="$errors->first('authority_limit')" hint="Blank means no limit"><x-form.input type="number" id="authority_limit" name="authority_limit" min="0" step="0.01" :value="$number('authority_limit', '')" /></x-field>
            <x-field label="Set aside for losses not reported yet (% of premium earned)" name="ibnr_rate" required :error="$errors->first('ibnr_rate')"><x-form.input type="number" id="ibnr_rate" name="ibnr_rate" min="0" max="100" step="0.0001" :value="$number('ibnr_rate')" required /></x-field>
            <x-field label="Excess (% of the loss)" name="excess_rate" required :error="$errors->first('excess_rate')" hint="The part of a loss the customer pays"><x-form.input type="number" id="excess_rate" name="excess_rate" min="0" max="100" step="0.0001" :value="$number('excess_rate')" required /></x-field>
            <x-field label="Excess, at least (TZS)" name="excess_min" required :error="$errors->first('excess_min')"><x-form.input type="number" id="excess_min" name="excess_min" min="0" step="0.01" :value="$number('excess_min')" required /></x-field>
        </div>
    </x-section>
    <x-section icon="ph-file-text" title="Printed on the policy">
        <div class="grid lg:grid-cols-2 gap-4">
            <x-field label="What is covered" name="covers" :error="$errors->first('covers')" hint="One line for each cover"><x-form.textarea id="covers" name="covers" rows="5">{{ old('covers', $product->covers) }}</x-form.textarea></x-field>
            <x-field label="What is not covered" name="exclusions" :error="$errors->first('exclusions')" hint="One line for each exclusion"><x-form.textarea id="exclusions" name="exclusions" rows="5">{{ old('exclusions', $product->exclusions) }}</x-form.textarea></x-field>
        </div>
        <label class="flex items-center gap-2 text-sm mt-4"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> Can be sold</label>
    </x-section>
    <div class="flex justify-end gap-3"><a href="{{ $back }}" class="kade-btn kade-btn-outline">Cancel</a><button type="submit" class="kade-btn kade-btn-primary">Save product</button></div>
</form>
@endsection
