@extends('layouts.app')

@section('title', 'Transfer - ' . $account->account_no . ' - FedhaDesk')

@section('content')
<x-page-head icon="ph-arrows-left-right" title="Transfer from {{ $account->account_no }}" subtitle="Move funds to another savings account">
    <x-slot:actions>
        <a href="{{ route('savings.show', $account) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Account</span>
        </a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2">
        <x-section icon="ph-paper-plane-tilt" title="Transfer Funds" subtitle="Select the destination account and amount">
            <form method="POST" action="{{ route('savings.transfer.post', $account) }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="md:col-span-2">
                        <x-field label="Destination Account" name="to_account_id" required :error="$errors->first('to_account_id')">
                            <x-form.select name="to_account_id" required>
                                <option value="">-- Select Account --</option>
                                @foreach($accounts as $a)
                                    <option value="{{ $a->id }}">{{ $a->account_no }} - {{ $a->client?->full_name ?? '' }}</option>
                                @endforeach
                            </x-form.select>
                        </x-field>
                    </div>
                    <div class="md:col-span-2">
                        <x-field label="Amount (TZS)" name="amount" required :error="$errors->first('amount')">
                            <x-form.input type="number" step="0.01" min="0.01" name="amount" required placeholder="0.00" />
                        </x-field>
                    </div>
                    <div class="md:col-span-2">
                        <x-field label="Reference" name="reference">
                            <x-form.input type="text" name="reference" placeholder="e.g., Internal transfer" />
                        </x-field>
                    </div>
                </div>
                @include('savings._signed')
                <div class="flex items-center gap-3 pt-2">
                    <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Confirm this transfer? Review the amount before proceeding.">
                        <i class="ph ph-arrows-left-right"></i>
                        Transfer
                    </button>
                    <a href="{{ route('savings.show', $account) }}" class="kade-btn kade-btn-outline">Cancel</a>
                </div>
            </form>
        </x-section>
    </div>

    <div class="card h-full">
        <div class="card-header">
            <div>
                <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                    <div class="section-icon"><i class="ph ph-info"></i></div>
                    Account Details
                </h3>
                <p class="text-xs text-gray-500 mt-0.5">Source account summary</p>
            </div>
        </div>
        <div class="card-body space-y-3 text-sm">
            <div class="flex justify-between pb-2 border-b border-gray-100">
                <span class="text-gray-500">Account</span>
                <span class="font-semibold text-gray-900">{{ $account->account_no }}</span>
            </div>
            <div class="flex justify-between pb-2 border-b border-gray-100">
                <span class="text-gray-500">Client</span>
                <span class="font-semibold text-gray-900">{{ $account->client?->full_name ?? '—' }}</span>
            </div>
            <div class="flex justify-between pb-2 border-b border-gray-100">
                <span class="text-gray-500">Product</span>
                <span class="font-semibold text-gray-900">{{ $account->product?->name ?? '—' }}</span>
            </div>
            <div class="flex justify-between pt-2 rounded-lg px-3 py-3" style="background: rgba(131,135,183,0.12);">
                <span class="font-medium text-gray-700">Current Balance</span>
                <span class="font-bold" style="color:#4E5186;">TZS {{ number_format($account->balance) }}</span>
            </div>
        </div>
    </div>
</div>
@endsection