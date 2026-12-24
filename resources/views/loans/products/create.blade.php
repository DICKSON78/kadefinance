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
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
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
                <x-field label="Interest Rate (%)" name="interest_rate" required>
                    <x-form.input type="number" name="interest_rate" value="{{ old('interest_rate', $product->interest_rate) }}" step="0.01" required/>
                </x-field>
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
                    </x-form.select>
                </x-field>
            </div>
        </x-section>

        <div class="space-y-6">
            <x-section icon="ph-sliders-horizontal" title="Standards" subtitle="Amount, tenure, fees and guarantee rules">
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
                    <div class="md:col-span-2 flex items-center gap-3 mt-1">
                        <input type="hidden" name="requires_collateral" value="0">
                        <input type="checkbox" name="requires_collateral" value="1" class="rounded" style="accent-color:#4E5186" {{ old('requires_collateral', $product->requires_collateral ?? false) ? 'checked' : '' }}>
                        <label class="text-sm text-gray-600">Requires collateral</label>
                    </div>
                    <x-field label="Number of Guarantors" name="requires_guarantors">
                        <x-form.input type="number" name="requires_guarantors" value="{{ old('requires_guarantors', $product->requires_guarantors ?? 0) }}" min="0" max="2"/>
                    </x-field>
                    <x-field label="Largest installment (% of what the client keeps each month)" name="max_installment_share" hint="Leave empty for no limit. Above it, only a director can approve, with a reason." :error="$errors->first('max_installment_share')">
                        <x-form.input type="number" id="max_installment_share" name="max_installment_share" value="{{ old('max_installment_share', $product->max_installment_share ?? null) }}" min="1" max="100" step="any"/>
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
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                <i class="ph ph-floppy-disk"></i>
                <span>Save Product</span>
            </button>
        </div>
    </div>
</form>
@endsection