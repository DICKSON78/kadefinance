@extends('layouts.app')

@section('title', 'Open Savings Account - KADEFinance')

@section('content')
<x-page-head icon="fa-piggy-bank" title="Open Savings Account" subtitle="Select a client and savings product to open an account">
    <x-slot:actions>
        <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i>
            <span>Back to List</span>
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="fas fa-exclamation-triangle mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<form action="{{ route('savings.store') }}" method="POST">
    @csrf
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <x-section icon="fa-user-plus" title="Account Details" subtitle="Choose the client and savings product">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Client" name="client_id" required>
                        <x-form.select name="client_id" required>
                            <option value="">Select client...</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}" {{ old('client_id') == $client->id ? 'selected' : '' }}>{{ $client->full_name }} — {{ $client->client_no }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Savings Product" name="product_id" required>
                        <x-form.select name="product_id" required>
                            <option value="">Select product...</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" {{ old('product_id') == $product->id ? 'selected' : '' }}>{{ $product->name }} — {{ number_format($product->interest_rate, 2) }}% / {{ $product->interest_frequency }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Opening Date" name="opened_at">
                        <x-form.input type="date" name="opened_at" value="{{ old('opened_at', now()->toDateString()) }}" />
                    </x-field>
                </div>
            </x-section>
        </div>

        <div class="lg:col-span-1">
            <div class="card lg:sticky lg:top-24" style="border-top: 3px solid #800020;">
                <div class="card-header">
                    <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-info-circle text-sm" style="color:#800020;"></i>
                        Notes
                    </h3>
                </div>
                <div class="card-body space-y-3 text-sm text-gray-500">
                    <p>The account number will be generated automatically by the system.</p>
                    <p>The opening balance will be <strong class="text-gray-900">TZS 0</strong>. The first deposit can be made after the account is opened.</p>
                    <p>Minimum deposit: <strong class="text-gray-900">TZS {{ number_format(optional($products->first())->min_deposit ?? 500, 0) }}</strong></p>
                    <p>Minimum balance to earn interest: <strong class="text-gray-900">TZS {{ number_format(optional($products->first())->min_balance_for_interest ?? 0, 0) }}</strong></p>
                </div>
                <div class="card-body pt-0">
                    <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                        <i class="fas fa-save"></i>
                        <span>Open Account</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection