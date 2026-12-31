@extends('layouts.app')

@section('title', 'Open Savings Account - FedhaDesk')

@section('content')
<x-page-head icon="ph-piggy-bank" title="Open Savings Account" subtitle="Select a client and savings product to open an account">
    <x-slot:actions>
        <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to List</span>
        </a>
    </x-slot:actions>
</x-page-head>

@if($onlyCompulsory)<div class="notice notice-info mb-4"><i class="ph ph-scales"></i><span>A Tier 2 institution takes only compulsory savings, so only those products are listed.</span></div>@endif
<form action="{{ route('savings.store') }}" method="POST">
    @csrf
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <x-section icon="ph-user-plus" title="Account Details" subtitle="Choose the client and savings product">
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
                                <option value="{{ $product->id }}" {{ old('product_id') == $product->id ? 'selected' : '' }}>{{ $product->name }} — {{ (float) $product->interest_rate }}% a year</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                </div>
            </x-section>
            <x-section class="mt-6" icon="ph-users" title="Owners and signatures" subtitle="Who the account belongs to, and who signs when money leaves">@include('savings._owners')</x-section>
        </div>

        <div class="lg:col-span-1">
            <div class="card lg:sticky lg:top-24">
                <div class="card-header">
                    <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                        <i class="ph ph-info text-sm" style="color:#4E5186;"></i>
                        Notes
                    </h3>
                </div>
                <div class="card-body space-y-3 text-sm text-gray-500">
                    <p>The account number is given by the system.</p>
                    <p>Money is paid in after the account is open. Then print the account form and have it signed.</p>
                    <p>Minimum deposit: <strong class="text-gray-900">TZS {{ number_format(optional($products->first())->min_deposit ?? 500, 0) }}</strong></p>
                    <p>Minimum balance to earn interest: <strong class="text-gray-900">TZS {{ number_format(optional($products->first())->min_balance_for_interest ?? 0, 0) }}</strong></p>
                </div>
                <div class="card-body pt-0">
                    <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                        <i class="ph ph-floppy-disk"></i>
                        <span>Open Account</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection