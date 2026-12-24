@extends('layouts.app')

@section('title', 'Apply for Loan - KADEFinance')

@section('content')
<x-page-head icon="ph-hand-coins" title="Apply for Loan" subtitle="Enter the loan application details">
    <x-slot:actions>
        <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Loans</span>
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar mb-6" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="ph ph-warning mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $e) <li>{{ $e }}</li> @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<div x-data="loanApp()" x-init="init()">
    <form method="POST" action="{{ route('loans.store') }}" @submit="onSubmit" x-ref="form">
        @csrf
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">

            {{-- Section 1: Application Details --}}
            <div class="p-6">
                <div class="flex items-center mb-6">
                    <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
                        <i class="ph ph-signature" style="color:#2F5D5B;"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">Application Details</h3>
                        <p class="text-sm text-gray-600">Client, product and loan terms</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <x-field label="Client" name="client_id" required>
                        <x-form.select name="client_id" x-model="form.client_id" @change="loadAiScore()" required>
                            <option value="">Select client...</option>
                            @foreach($clients as $client)
                                <option value="{{ $client->id }}">{{ $client->full_name }} — {{ $client->client_no }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Loan Product" name="product_id" required>
                        <x-form.select name="product_id" x-model="form.product_id" @change="previewSchedule()" required>
                            <option value="">Select product...</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" data-rate="{{ $product->interest_rate }}" data-method="{{ $product->interest_method }}" data-fee="{{ $product->processing_fee_pct }}" data-unit="{{ $product->duration_unit ?? 'months' }}">{{ $product->name }} — {{ number_format($product->interest_rate, 2) }}% / {{ $product->interest_method }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Applied Amount (TZS)" name="applied_amount" required>
                        <x-form.input type="number" name="applied_amount" x-model="form.amount" @input="previewSchedule()" placeholder="1000000" required min="1000" step="1000"/>
                    </x-field>
                    <x-field label="Tenure (months, or weeks for weekly products)" name="tenor" required>
                        <x-form.input type="number" name="tenor" x-model="form.tenor" @input="previewSchedule()" placeholder="12" required min="1"/>
                    </x-field>
                    <x-field label="Client Type" name="client_type">
                        <x-form.select name="client_type">
                            <option value="individual">Individual</option>
                            <option value="group">Group</option>
                        </x-form.select>
                    </x-field>
                    <div class="md:col-span-2">
                        <x-field label="Loan Purpose" name="purpose">
                            <x-form.textarea name="purpose" rows="3" placeholder="e.g., Expanding business...">{{ old('purpose') }}</x-form.textarea>
                        </x-field>
                    </div>
                </div>
            </div>

            {{-- Section 2: Guarantors --}}
            <div class="p-6 bg-gray-50 border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
                        <i class="ph ph-handshake" style="color:#2F5D5B;"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">Guarantors</h3>
                        <p class="text-sm text-gray-600">Guarantors the product requires, and servicing details</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <x-field label="Guarantor 1" name="guarantor1_id">
                        <x-form.select name="guarantor1_id">
                            <option value="">— Select —</option>
                            @foreach($guarantors as $g)
                                <option value="{{ $g->id }}">{{ $g->full_name }} — {{ $g->phone }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Guarantor 2" name="guarantor2_id">
                        <x-form.select name="guarantor2_id">
                            <option value="">— Select —</option>
                            @foreach($guarantors as $g)
                                <option value="{{ $g->id }}">{{ $g->full_name }} — {{ $g->phone }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Loan Officer" name="loan_officer_id">
                        <x-form.select name="loan_officer_id">
                            <option value="">— Select —</option>
                            @foreach($officers as $off)
                                <option value="{{ $off->id }}">{{ $off->name ?? $off->email }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <x-field label="Branch" name="branch_id">
                        <x-form.select name="branch_id">
                            <option value="">— Select —</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </x-form.select>
                    </x-field>
                    <div class="md:col-span-2">
                        <x-field label="Additional Notes" name="notes">
                            <x-form.textarea name="notes" rows="2" placeholder="Links, references...">{{ old('notes') }}</x-form.textarea>
                        </x-field>
                    </div>
                </div>
            </div>

            {{-- Section 3: AI Credit Assessment --}}
            <div class="p-6 bg-white border-t border-gray-200">
                <div class="flex items-center mb-6">
                    <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
                        <i class="ph ph-brain" style="color:#2F5D5B;"></i>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900">AI Credit Assessment</h3>
                        <p class="text-sm text-gray-600">Auto-updates with the selected client</p>
                    </div>
                </div>
                <template x-if="aiLoading">
                    <div class="flex items-center gap-3 text-sm text-gray-500 py-2">
                        <i class="ph ph-spinner-gap animate-spin"></i> Computing scorecard...
                    </div>
                </template>
                <template x-if="!aiLoading && aiScore">
                    <div>
                        <div class="flex flex-wrap items-center gap-6">
                            <div class="flex items-center gap-4">
                                <div class="relative w-20 h-20">
                                    <svg viewBox="0 0 120 120" class="w-20 h-20 -rotate-90">
                                        <circle cx="60" cy="60" r="52" fill="none" stroke="#e5e7eb" stroke-width="12" />
                                        <circle cx="60" cy="60" r="52" fill="none"
                                            stroke="hsl(0, 70%, 40%)"
                                            stroke-width="12" stroke-linecap="round"
                                            stroke-dasharray="0 326.7"
                                            x-bind:stroke-dasharray="(aiScore.score / 100 * 326.7) + ' 326.7'"
                                            x-bind:stroke="'hsl(' + Math.max(0, 120 - aiScore.score * 1.2) + ', 70%, 40%)'" />
                                    </svg>
                                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                                        <span class="text-xl font-bold" style="color:#2F5D5B;" x-text="aiScore.score"></span>
                                    </div>
                                </div>
                                <div>
                                    <div class="text-xs uppercase tracking-wider text-gray-400">Rating</div>
                                    <div class="text-lg font-bold" x-text="aiScore.rating.replace(/_/g, ' ')" style="color:#2F5D5B;"></div>
                                </div>
                            </div>
                            <div class="flex-1">
                                <p class="text-sm" x-text="aiScore.recommendation"></p>
                                <template x-if="aiScore.flags && aiScore.flags.length">
                                    <div class="mt-2 space-y-1" x-show="aiScore.flags && aiScore.flags.length">
                                        <div class="flex items-start gap-2 text-xs rounded-lg px-2 py-1" style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c;" x-for="f in aiScore.flags" :key="f">
                                            <i class="ph ph-warning mt-0.5"></i><span x-text="f"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <div class="mt-4 grid grid-cols-2 md:grid-cols-3 gap-3">
                            <template x-for="f in aiScore.factors" :key="f.key">
                                <div class="rounded-xl px-3 py-2.5 border border-gray-100">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-semibold text-gray-700" x-text="f.label"></span>
                                        <span class="text-xs font-bold" style="color:#2F5D5B;" x-text="f.points + '/' + f.max"></span>
                                    </div>
                                    <div class="w-full h-1.5 mt-1 rounded-full bg-gray-200 overflow-hidden">
                                        <div class="h-full rounded-full" style="background:#6E72A8;"
                                            x-bind:style="'width: ' + (f.max ? f.points / f.max * 100 : 0) + '%; background:#6E72A8;'"></div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-if="!aiLoading && !aiScore">
                    <div class="text-sm text-gray-400 py-1">
                        <i class="ph ph-info"></i>
                        Select a client to view the transparent AI decision-support score.
                    </div>
                </template>
            </div>

            {{-- Section 4: Repayment Schedule --}}
            <div class="p-6 bg-gray-50 border-t border-gray-200">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center">
                        <div class="h-10 w-10 rounded-lg flex items-center justify-center mr-3 flex-shrink-0" style="background: rgba(47,93,91,0.08);">
                            <i class="ph ph-calendar-check" style="color:#2F5D5B;"></i>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-gray-900">Repayment Schedule</h3>
                            <p class="text-sm text-gray-600">Preview generated from product, amount and tenure</p>
                        </div>
                    </div>
                    <span x-show="loading" class="text-xs text-gray-400"><i class="ph ph-spinner-gap animate-spin"></i></span>
                </div>
                <template x-if="problem">
                    <p class="text-sm font-semibold mb-3" style="color:#b91c1c;" x-text="problem"></p>
                </template>
                <template x-if="!schedule">
                    <div class="text-center py-8 text-gray-400">
                        <i class="ph ph-calendar-blank text-3xl mb-2 block opacity-50"></i>
                        <p class="text-sm">Select product, amount and tenure to view schedule</p>
                    </div>
                </template>
                <template x-if="schedule">
                    <div>
                        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-4">
                            <div class="rounded-lg p-3" style="background:#f8fafc;">
                                <p class="text-xs text-gray-500">Tenure</p>
                                <p class="text-sm font-bold text-gray-900" x-text="form.tenor + ' ' + schedule.tenor_unit"></p>
                            </div>
                            <div class="rounded-lg p-3" style="background:#f8fafc;">
                                <p class="text-xs text-gray-500">Amount</p>
                                <p class="text-sm font-bold text-gray-900" x-text="'TZS ' + Number(form.amount).toLocaleString()"></p>
                            </div>
                            <div class="rounded-lg p-3" style="background:#f8fafc;">
                                <p class="text-xs text-gray-500">Method</p>
                                <p class="text-sm font-semibold text-gray-900" x-text="schedule.interest_method"></p>
                                <p class="text-xs text-gray-500" x-text="schedule.nominal_rate + '% per year' + (schedule.effective_rate !== null ? ', effective ' + schedule.effective_rate + '%' : '')"></p>
                            </div>
                            <div class="rounded-lg p-3" style="background:#f8fafc;">
                                <p class="text-xs text-gray-500">Total Interest</p>
                                <p class="text-sm font-bold text-gray-900" x-text="'TZS ' + schedule.total_interest.toLocaleString()"></p>
                            </div>
                            <div class="rounded-lg p-3" style="background:#F3F8F7; border:1px solid #B5D0CD;">
                                <p class="text-xs" style="color:#2F5D5B;">Total Repayable</p>
                                <p class="text-sm font-bold" style="color:#2F5D5B;" x-text="'TZS ' + schedule.total_repayable.toLocaleString()"></p>
                            </div>
                            <div class="rounded-lg p-3" style="background:#f0fdf4; border:1px solid #bbf7d0;">
                                <p class="text-xs text-emerald-600">Net Disbursement</p>
                                <p class="text-sm font-bold text-emerald-600" x-text="'TZS ' + schedule.net_disbursement.toLocaleString()"></p>
                            </div>
                        </div>
                        <div class="max-h-64 overflow-y-auto border border-gray-200 rounded-lg">
                            <table class="w-full text-xs">
                                <thead class="sticky top-0" style="background:#F1F2F7;">
                                    <tr>
                                        <th class="text-left p-2">#</th>
                                        <th class="text-right p-2">Principal</th>
                                        <th class="text-right p-2">Interest</th>
                                        <th class="text-right p-2">Total</th>
                                        <th class="text-right p-2">Balance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="row in schedule.rows" :key="row.no">
                                        <tr class="border-t border-gray-100">
                                            <td class="p-2 font-semibold" style="color:#2F5D5B;" x-text="row.no"></td>
                                            <td class="p-2 text-right" x-text="Number(row.principal).toLocaleString()"></td>
                                            <td class="p-2 text-right" x-text="Number(row.interest).toLocaleString()"></td>
                                            <td class="p-2 text-right font-semibold" x-text="Number(row.total).toLocaleString()"></td>
                                            <td class="p-2 text-right text-gray-500" x-text="Number(row.balance).toLocaleString()"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Action bar --}}
            <div class="bg-gray-50 px-6 py-5 border-t border-gray-200 flex items-center justify-end gap-3">
                <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline">
                    <i class="ph ph-x"></i> Cancel
                </a>
                <button type="submit" class="kade-btn kade-btn-primary" :disabled="loading">
                    <i class="ph ph-paper-plane-tilt"></i>
                    <span>Submit Loan Application</span>
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
    function loanApp() {
        return {
            form: {
                product_id: '{{ old('product_id') }}',
                amount: '{{ old('applied_amount') }}',
                tenor: '{{ old('tenor') }}',
                client_id: '{{ old('client_id') }}',
            },
            schedule: null,
            problem: null,
            aiScore: null,
            aiLoading: false,
            loading: false,

            init() {
                if (this.form.product_id && this.form.amount && this.form.tenor) {
                    this.previewSchedule();
                }
                if (this.form.client_id) {
                    this.loadAiScore();
                }
            },

            async loadAiScore() {
                if (!this.form.client_id) { this.aiScore = null; return; }
                this.aiLoading = true;
                try {
                    const resp = await fetch('{{ route('credit.assess') }}?' + new URLSearchParams({
                        client_id: this.form.client_id,
                    }));
                    const data = await resp.json();
                    this.aiScore = data.ok ? data : null;
                } catch (e) {
                    console.error(e);
                } finally {
                    this.aiLoading = false;
                }
            },

            async previewSchedule() {
                if (!this.form.product_id || !this.form.amount || !this.form.tenor) return;
                this.loading = true;
                try {
                    const resp = await fetch('{{ route('loans.schedule-preview') }}?' + new URLSearchParams({
                        product_id: this.form.product_id,
                        applied_amount: this.form.amount,
                        tenor: this.form.tenor,
                    }));
                    const data = await resp.json();
                    this.schedule = data.ok ? data : null;
                    this.problem = data.ok ? null : (data.message ?? null);
                } catch (e) {
                    console.error(e);
                } finally {
                    this.loading = false;
                }
            },

            async onSubmit(e) {
                if (!(await kfConfirm({ title: 'Submit loan application', message: 'Are you sure you want to submit the loan application?' }))) {
                    e.preventDefault();
                }
            }
        };
    }
</script>
@endpush
@endsection