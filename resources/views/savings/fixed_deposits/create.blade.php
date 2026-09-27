@extends('layouts.app')

@section('title', 'Open Fixed Deposit - KADEFinance')

@section('content')
<x-page-head icon="fa-clock" title="Open Fixed Deposit" subtitle="Deposit for a set period and earn attractive interest">
    <x-slot:actions>
        <a href="{{ route('savings.fixed_deposits') }}" class="kade-btn kade-btn-outline">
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

<div x-data="fdPreview()" x-init="init()">
    <form method="POST" action="{{ route('savings.fixed_deposits.store') }}">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                <x-section icon="fa-file-signature" title="Deposit Details" subtitle="Client, principal and deposit terms">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <x-field label="Client" name="client_id" required>
                            <x-form.select name="client_id" x-model="form.client_id" required>
                                <option value="">Select client...</option>
                                @foreach($clients as $client)
                                    <option value="{{ $client->id }}">{{ $client->full_name }} — {{ $client->client_no }}</option>
                                @endforeach
                            </x-form.select>
                        </x-field>
                        <x-field label="Principal Amount (TZS)" name="principal_amount" required>
                            <x-form.input type="number" name="principal_amount" x-model="form.principal" @input="update()" placeholder="1000000" required min="5000" step="1000" />
                        </x-field>
                        <x-field label="Tenor (Days)" name="tenor_days" required>
                            <x-form.input type="number" name="tenor_days" x-model="form.tenor" @input="update()" placeholder="365" required min="30" />
                        </x-field>
                        <x-field label="Interest Rate (%)" name="interest_rate" required>
                            <x-form.input type="number" name="interest_rate" x-model="form.rate" @input="update()" placeholder="10" required min="0" step="0.01" />
                        </x-field>
                        <x-field label="Start Date" name="start_date">
                            <x-form.input type="date" name="start_date" x-model="form.start_date" @change="update()" value="{{ old('start_date', now()->toDateString()) }}" />
                        </x-field>
                        <div class="md:col-span-2 flex items-center gap-3 mt-1">
                            <input type="hidden" name="auto_renewal" value="0">
                            <input type="checkbox" name="auto_renewal" value="1" x-model="form.renewal" class="rounded" style="accent-color:#800020">
                            <label class="text-sm text-gray-600">Auto-renewal when the deposit matures</label>
                        </div>
                    </div>
                </x-section>
            </div>

            <div class="lg:col-span-1">
                <div class="card lg:sticky lg:top-24" style="border-top: 3px solid #800020;">
                    <div class="card-header">
                        <h3 class="font-semibold text-gray-900 flex items-center gap-2">
                            <i class="fas fa-calculator text-sm" style="color:#800020;"></i>
                            Interest Estimate
                        </h3>
                    </div>
                    <div class="card-body space-y-3">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Principal</span>
                            <span class="font-semibold text-gray-900" x-text="'TZS ' + Number(form.principal || 0).toLocaleString()"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Expected Interest</span>
                            <span class="font-semibold text-emerald-600" x-text="'TZS ' + computed.interest.toLocaleString()"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-500">Maturity Date</span>
                            <span class="font-medium text-gray-900" x-text="computed.maturity_date || '—'"></span>
                        </div>
                        <div class="flex justify-between text-sm border-t pt-3" style="border-color:#800020 !important;">
                            <span class="font-bold" style="color:#800020;">Maturity Amount</span>
                            <span class="font-bold" style="color:#800020;" x-text="'TZS ' + computed.maturity.toLocaleString()"></span>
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
    function fdPreview() {
        return {
            form: {
                principal: '{{ old('principal_amount') }}',
                tenor: '{{ old('tenor_days') }}',
                rate: '{{ old('interest_rate') }}',
                start_date: '{{ old('start_date', now()->toDateString()) }}',
                renewal: '{{ old('auto_renewal', $deposit->auto_renewal ?? false) ? 'true' : 'false' }}',
            },
            computed: { interest: 0, maturity: 0, maturity_date: '—' },
            init() { this.update(); },
            update() {
                const p = parseFloat(this.form.principal) || 0;
                const t = parseInt(this.form.tenor) || 0;
                const r = parseFloat(this.form.rate) || 0;
                const interest = Math.round(p * r / 100 * t / 365);
                this.computed.interest = interest;
                this.computed.maturity = p + interest;
                if (this.form.start_date && t > 0) {
                    const d = new Date(this.form.start_date);
                    d.setDate(d.getDate() + t);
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