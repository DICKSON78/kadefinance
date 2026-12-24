@extends('layouts.app')

@section('title', 'Edit Loan - FedhaDesk')

@section('content')
<x-page-head icon="ph-note-pencil" title="Edit Loan Application" subtitle="{{ $loan->loan_no }} — Client: {{ $loan->client?->full_name }}">
    <x-slot:actions>
        <a href="{{ route('loans.show', $loan) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </x-slot:actions>
</x-page-head>

<form method="POST" action="{{ route('loans.update', $loan) }}">
    @csrf
    @method('PUT')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <x-section icon="ph-signature" title="Application Details" subtitle="Product, terms and purpose">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Loan Product" name="product">
                        <x-form.input type="text" class="bg-gray-100" value="{{ $loan->product?->name }}" disabled/>
                    </x-field>
                    <x-field label="Client" name="client">
                        <x-form.input type="text" class="bg-gray-100" value="{{ $loan->client?->full_name }}" disabled/>
                    </x-field>
                    <x-field label="Amount (TZS)" name="applied_amount" required>
                        <x-form.input type="number" name="applied_amount" required min="1000" step="1000"
                               value="{{ old('applied_amount', $loan->applied_amount) }}"/>
                    </x-field>
                    <x-field label="Tenure ({{ ucfirst($loan->tenor_unit ?? 'months') }})" name="tenor" required>
                        <x-form.input type="number" name="tenor" required min="1"
                               value="{{ old('tenor', $loan->tenor) }}"/>
                    </x-field>
                    <div class="md:col-span-2">
                        <x-field label="Loan Purpose" name="purpose">
                            <x-form.textarea name="purpose" rows="3" placeholder="e.g., Expanding business...">{{ old('purpose', $loan->purpose) }}</x-form.textarea>
                        </x-field>
                    </div>
                </div>
            </x-section>

            <x-section icon="ph-handshake" title="Guarantors" subtitle="Optional guarantors">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Guarantor 1" name="guarantor1_id">
                        <x-form.select name="guarantor1_id">
                            <option value="">— Select —</option>
                            @foreach($guarantors as $g)
                                <option value="{{ $g->id }}" @selected($loan->guarantor1_id == $g->id)>{{ $g->full_name }} — {{ $g->phone }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Guarantor 2" name="guarantor2_id">
                        <x-form.select name="guarantor2_id">
                            <option value="">— Select —</option>
                            @foreach($guarantors as $g)
                                <option value="{{ $g->id }}" @selected($loan->guarantor2_id == $g->id)>{{ $g->full_name }} — {{ $g->phone }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                </div>
            </x-section>
        </div>

        <div>
            <div class="card lg:sticky lg:top-24">
                <div class="card-body">
                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between">
                            <span class="text-gray-500">Loan Number</span>
                            <span class="font-semibold">{{ $loan->loan_no }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Status</span>
                            <span class="badge badge-brand">{{ str_replace('_',' ',$loan->status) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Interest</span>
                            <span class="font-semibold">{{ $loan->rate_description }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Processing Fee</span>
                            <span class="font-semibold">TZS {{ number_format($loan->processing_fee) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Insurance</span>
                            <span class="font-semibold">TZS {{ number_format($loan->insurance_fee) }}</span>
                        </div>
                        @if($loan->other_fees > 0)
                        <div class="flex justify-between">
                            <span class="text-gray-500">Other charges</span>
                            <span class="font-semibold">TZS {{ number_format($loan->other_fees) }}</span>
                        </div>
                        @endif
                        <div class="pt-4">
                            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center">
                                <i class="ph ph-floppy-disk"></i> Save Changes
                            </button>
                        </div>
                        <p class="text-xs text-gray-400 text-center">Changes apply only to a pending application.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection