@extends('layouts.app')

@section('title', 'Open Recurring Deposit - KADEFinance')

@section('content')
<x-page-head icon="fa-calendar-alt" title="Open Recurring Deposit" subtitle="Build wealth with regular monthly contributions">
    <x-slot:actions>
        <a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline">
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

<div x-data="rdPreview()" x-init="init()">
    <form method="POST" action="{{ route('savings.recurring_deposits.store') }}">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <x-section icon="fa-file-signature" title="Deposit Details" subtitle="Client, contribution and deposit terms">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <x-field label="Client" name="client_id" required>
<x-form.select name="client_id" x-model="form.client_id" required>
                            <option value="">Select client...</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}">{{ $client->full_name }} — {{ $client->client_no }}</option>
                            @endforeach
                        </x-form.select>
                        </x-field>
                        <x-field label="Monthly Contribution (TZS)" name="installment_amount" required>
                            <x-form.input type="number" name="installment_amount" x-model="form.amount" @input="update()" placeholder="50000" required min="1000" step="500" />
                        </x-field>
                        <x-field label="Number of Installments (Months)" name="total_installments" required>
                            <x-form.input type="number" name="total_installments" x-model="form.months" @input="update()" placeholder="12" required min="3" />
                        </x-field>
                        <x-field label="Interest Rate (%)" name="interest_rate" required>
                            <x-form.input type="number" name="interest_rate" x-model="form.rate" @input="update()" placeholder="8" required min="0" step="0.01" />
                        </x-field>
                        <x-field label="Start Date" name="start_date">
                            <x-form.input type="date" name="start_date" x-model="form.start_date" @change="update()" value="{{ old('start_date', now()->toDateString()) }}" />
                        </x-field>
                    </div>
                </x-section>
            </div>

            <div class="lg:col-span-1">
                <div class="card lg:sticky lg:top-24" style="border-top: 3px solid #800020;">
                    <div class="card-header">
                        <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-calculator text-sm" style="color:#800020;"></i>
                            Deposit Summary
                        </h3>
                    </div>
                    <div class="card-body space-y-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Monthly Contribution</span>
                            <span class="font-semibold text-gray-900" x-text="'TZS ' + Number(form.amount || 0).toLocaleString()"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Total Installments</span>
                            <span class="font-semibold text-gray-900" x-text="form.months || 0"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Total Contributions (Without Interest)</span>
                            <span class="font-semibold text-emerald-600" x-text="'TZS ' + computed.principal.toLocaleString()"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Frequency</span>
                            <span class="font-medium text-gray-900">Monthly</span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Maturity Date</span>
                            <span class="font-medium text-gray-900" x-text="computed.maturity_date || '—'"></span>
                        </div>
                        <div class="flex justify-between text-sm border-t pt-3" style="border-color:#800020 !important;">
                            <span class="font-bold" style="color:#800020;">Final Contribution Total</span>
                            <span class="font-bold" style="color:#800020;" x-text="'TZS ' + computed.total.toLocaleString()"></span>
                        </div>
                        <div class="pt-2">
                            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                                <i class="fas fa-save"></i>
                                <span>Open Deposit</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
    function rdPreview() {
        return {
            form: {
                amount: '{{ old('installment_amount') }}',
                months: '{{ old('total_installments') }}',
                rate: '{{ old('interest_rate') }}',
                start_date: '{{ old('start_date', now()->toDateString()) }}',
            },
            computed: { principal: 0, total: 0, maturity_date: '—' },
            init() { this.update(); },
            update() {
                const a = parseFloat(this.form.amount) || 0;
                const m = parseInt(this.form.months) || 0;
                this.computed.principal = a * m;
                this.computed.total = Math.round(a * m * (1 + (parseFloat(this.form.rate) || 0) / 100));
                if (this.form.start_date && m > 0) {
                    const d = new Date(this.form.start_date);
                    d.setMonth(d.getMonth() + m);
                    this.computed.maturity_date = d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
                } else {
                    this.computed.maturity_date = '—';
                }
            }
        };
    }
</script>
@endpush
@endsection