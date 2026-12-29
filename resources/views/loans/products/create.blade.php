@extends('layouts.app')
@section('title', (isset($editing) ? 'Edit' : 'Add') . ' Loan Product - FedhaDesk')
@section('content')
<x-page-head icon="ph-package" title="{{ isset($editing) ? 'Edit Product' : 'Add Loan Product' }}" subtitle="{{ $product->name ?? 'New product' }}">
    <x-slot:actions>
        <a href="{{ route('loans.products') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </x-slot:actions>
</x-page-head>

<form method="POST" action="{{ isset($editing) ? route('loans.products.update', $product) : route('loans.products.store') }}">
    @csrf
    @if(isset($editing)) @method('PUT') @endif
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <div class="space-y-6">
        <x-section icon="ph-info" title="Basic Details" subtitle="Name, method and interest terms of the product">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="md:col-span-2">
                    <x-field label="Product Name" name="name" required>
                        <x-form.input type="text" name="name" value="{{ old('name', $product->name) }}" required/>
                    </x-field>
                </div>
                <x-field label="Code" name="code">
                    <x-form.input type="text" name="code" value="{{ old('code', $product->code) }}" placeholder="LP-001"/>
                </x-field>
                @if($categories->isNotEmpty())<x-field label="Category" name="loan_category_id"><x-form.select id="loan_category_id" name="loan_category_id"><option value="">None</option>@foreach($categories as $one)<option value="{{ $one->id }}" @selected(old('loan_category_id', $product->loan_category_id) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>@endif
                <x-field label="Interest Rate (%)" name="interest_rate" :hint="$baseRates->isEmpty() ? null : 'Worked out for you when the product follows a base rate'" :error="$errors->first('interest_rate')">
                    <x-form.input type="number" name="interest_rate" value="{{ old('interest_rate', (float) $product->interest_rate ?: '') }}" step="any" min="0"/>
                </x-field>
                @if($baseRates->isNotEmpty())
                    <x-field label="Follows a base rate" name="base_rate_id" hint="Running loans change with it"><x-form.select id="base_rate_id" name="base_rate_id"><option value="">No, the rate is fixed</option>@foreach($baseRates as $base)<option value="{{ $base->id }}" @selected(old('base_rate_id', $product->base_rate_id) == $base->id)>{{ $base->name }}, {{ (float) $base->valueOn(today())?->rate }}% a year</option>@endforeach</x-form.select></x-field>
                    <x-field label="Added to the base rate (% a year)" name="rate_margin" :error="$errors->first('rate_margin')"><x-form.input type="number" id="rate_margin" name="rate_margin" step="any" value="{{ old('rate_margin', (float) $product->rate_margin) }}"/></x-field>
                @endif
                <div class="md:col-span-2">
                    <x-field label="Description" name="description">
                        <x-form.textarea name="description" rows="2">{{ old('description', $product->description) }}</x-form.textarea>
                    </x-field>
                </div>
                <x-field label="Interest Method" name="interest_method" required>
                    <x-form.select name="interest_method" required>
                        <option value="declining_balance" {{ old('interest_method', $product->interest_method) === 'declining_balance' ? 'selected' : '' }}>Declining Balance</option>
                        <option value="flat" {{ old('interest_method', $product->interest_method) === 'flat' ? 'selected' : '' }}>Flat Rate</option>
                    </x-form.select>
                </x-field>
                <x-field label="Repayment Type" name="amortization_type">
                    <x-form.select name="amortization_type">
                        <option value="equal_installments" {{ old('amortization_type', $product->amortization_type ?? 'equal_installments') === 'equal_installments' ? 'selected' : '' }}>Equal Payments</option>
                        <option value="equal_principal" {{ old('amortization_type', $product->amortization_type) === 'equal_principal' ? 'selected' : '' }}>Equal Principal</option>
                    </x-form.select>
                </x-field>
                <x-field label="Interest Frequency" name="rate_frequency">
                    <x-form.select name="rate_frequency">
                        <option value="monthly" {{ old('rate_frequency', $product->rate_frequency ?? 'monthly') === 'monthly' ? 'selected' : '' }}>Monthly</option>
                        <option value="annually" {{ old('rate_frequency', $product->rate_frequency) === 'annually' ? 'selected' : '' }}>Annually</option>
                        <option value="once" @selected(old('rate_frequency', $product->rate_frequency) === 'once')>Once for the whole loan (flat)</option>
                    </x-form.select>
                </x-field>
            </div>
        </x-section>
        @include('loans.products._lending_rules')
        </div>

        <div class="space-y-6">
            <x-section icon="ph-sliders-horizontal" title="Standards" subtitle="Amount, tenure and fees">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Minimum Amount (TZS)" name="min_amount" required>
                        <x-form.input type="number" name="min_amount" value="{{ old('min_amount', $product->min_amount ?? 50000) }}" required/>
                    </x-field>
                    <x-field label="Maximum Amount (TZS)" name="max_amount" required>
                        <x-form.input type="number" name="max_amount" value="{{ old('max_amount', $product->max_amount ?? 10000000) }}" required/>
                    </x-field>
                    <x-field label="Minimum Tenure" name="min_duration">
                        <x-form.input type="number" name="min_duration" value="{{ old('min_duration', $product->min_duration ?? 1) }}"/>
                    </x-field>
                    <x-field label="Maximum Tenure" name="max_duration">
                        <x-form.input type="number" name="max_duration" value="{{ old('max_duration', $product->max_duration ?? 24) }}"/>
                    </x-field>
                    <x-field label="Unit" name="duration_unit">
                        <x-form.select name="duration_unit">
                            <option value="months" @selected(old('duration_unit', $product->duration_unit) !== 'weeks')>Months (monthly installments)</option>
                            <option value="weeks" @selected(old('duration_unit', $product->duration_unit) === 'weeks')>Weeks (weekly installments)</option>
                        </x-form.select>
                    </x-field>
                    <x-field label="Processing Fee (%)" name="processing_fee_pct">
                        <x-form.input type="number" name="processing_fee_pct" value="{{ old('processing_fee_pct', $product->processing_fee_pct ?? 0) }}" step="0.01"/>
                    </x-field>
                    <x-field label="Insurance Fee (%)" name="insurance_pct">
                        <x-form.input type="number" name="insurance_pct" value="{{ old('insurance_pct', $product->insurance_pct ?? 0) }}" step="0.01"/>
                    </x-field>
                    <x-field label="Insurer" name="insurer_id">
                        <x-form.select name="insurer_id">
                            <option value="">None: the institution carries the cover</option>
                            @foreach($insurers as $insurer)<option value="{{ $insurer->id }}" @selected(old('insurer_id', $product->insurer_id) == $insurer->id)>{{ $insurer->name }}</option>@endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Penalty (% per 30 days, or TZS if flat)" name="penalty_rate">
                        <x-form.input type="number" name="penalty_rate" value="{{ old('penalty_rate', $product->penalty_rate ?? 0) }}" step="0.01"/>
                    </x-field>
                    <x-field label="Penalty Type" name="penalty_type">
                        <x-form.select name="penalty_type">
                            <option value="percentage" {{ old('penalty_type', $product->penalty_type ?? 'percentage') === 'percentage' ? 'selected' : '' }}>% of late principal</option>
                            <option value="flat" {{ old('penalty_type', $product->penalty_type) === 'flat' ? 'selected' : '' }}>Flat amount (TZS) per late installment</option>
                        </x-form.select>
                    </x-field>
                    <x-field label="Principal Grace (installments with interest only)" name="grace_period_principal">
                        <x-form.input type="number" name="grace_period_principal" value="{{ old('grace_period_principal', $product->grace_period_principal ?? 0) }}"/>
                    </x-field>
                    <x-field label="Interest Grace (installments; interest is collected after)" name="grace_period_interest">
                        <x-form.input type="number" name="grace_period_interest" value="{{ old('grace_period_interest', $product->grace_period_interest ?? 0) }}"/>
                    </x-field>
                    <div class="md:col-span-2 mt-1">
                        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="rounded" style="accent-color:#4E5186" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }}>
                            Active product
                        </label>
                    </div>
                </div>
            </x-section>
            @include('loans.products._payment_rules')
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                <i class="ph ph-floppy-disk"></i>
                <span>Save Product</span>
            </button>
        </div>
    </div>
</form>
@endsection