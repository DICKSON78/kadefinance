@extends('layouts.app')

@section('title', ($loan->exists ? 'Edit '.$loan->loan_no : 'Apply for loan').' - FedhaDesk')

@section('content')
@php
    use App\Models\Document;
    $isNew = ! $loan->exists;
    $form = collect(['client_id', 'product_id', 'client_type', 'group_id', 'monthly_income', 'monthly_expenses', 'other_installments', 'sector_id', 'payout_method', 'payout_account', 'tenor', 'refinances_loan_id', 'expected_sales'])
        ->mapWithKeys(fn ($field) => [$field => (string) old($field, $loan->$field)])->put('amount', (string) old('applied_amount', $loan->applied_amount ? (float) $loan->applied_amount : ''));
    $clientFacts = $clients->mapWithKeys(fn ($client) => [$client->id => [
        'income' => (float) $client->monthly_income ? (float) $client->monthly_income : '', 'expenses' => (float) $client->monthly_expenses ? (float) $client->monthly_expenses : '', 'sector' => (string) $client->sector_id,
        'phone' => $client->phone, 'photo' => $client->photoUrl(), 'bank' => trim($client->bank_name.' '.$client->bank_account_no), 'work' => implode(', ', array_filter([$client->occupation, $client->employer])),
        'loans' => $running->get($client->id, collect())->map(fn ($open) => ['id' => (string) $open->id, 'label' => $open->loan_no.', TZS '.number_format((float) $open->owed).' left'])->values(),
        'groups' => $groups->filter(fn ($group) => $group->members->contains('id', $client->id))->pluck('id')->map(fn ($id) => (string) $id)->values(),
    ]]);
    $productFacts = $products->mapWithKeys(fn ($product) => [$product->id => [
        'min' => (float) $product->min_amount, 'max' => (float) $product->max_amount, 'shortest' => max(1, (int) $product->min_duration), 'longest' => (int) $product->max_duration,
        'unit' => $product->duration_unit ?? 'months', 'guarantors' => (int) $product->requires_guarantors, 'collateral' => (bool) $product->requires_collateral, 'sales' => $product->is_from_sales ? (float) $product->sales_share : 0,
    ]]);
@endphp
<x-page-head :title="$isNew ? 'Apply for loan' : 'Edit application'" :subtitle="$isNew ? null : e($loan->loan_no.', '.$loan->client?->full_name)" :backUrl="$isNew ? route('loans.index') : route('loans.show', $loan)" />

<form method="POST" action="{{ $isNew ? route('loans.store') : route('loans.update', $loan) }}" enctype="multipart/form-data" x-data="loanApplication()" @submit="checkFiles($event)" class="grid lg:grid-cols-3 gap-4 items-start">
    @csrf
    @unless($isNew) @method('PUT') @endunless
    @if($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif

    <div class="lg:col-span-2 space-y-4 min-w-0">
        <x-steps top :save="$isNew ? 'Submit application' : 'Save changes'" :saveIcon="$isNew ? 'ph-paper-plane-tilt' : 'ph-floppy-disk'" :drafts="$isNew" :filled="! $isNew">
        <x-section icon="ph-user" title="Borrower">
            <x-photo-field name="photo" label="Photo of the borrower" hint="Kept with the borrower, and shown wherever their name is." class="mb-5" x-show="form.client_id" x-bind:data-url="client.photo ?? ''" />
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <x-field label="Client" name="client_id" required :error="$errors->first('client_id')">
                        <x-form.select id="client_id" :name="$isNew ? 'client_id' : null" x-model="form.client_id" @change="clientChosen()" required :disabled="! $isNew">
                            <option value="">Choose a client</option>
                            @foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach
                        </x-form.select>
                    </x-field>
                    <p class="form-help" x-show="client.phone" x-text="[client.phone, client.work, client.bank].filter(Boolean).join(' | ')"></p>
                </div>
                <x-field label="Borrowing as" name="client_type"><x-form.select id="client_type" name="client_type" x-model="form.client_type"><option value="individual">Individual</option><option value="group">Member of a group</option></x-form.select></x-field>
                <div x-show="form.client_type === 'group'">
                    <x-field label="Group" name="group_id" required :error="$errors->first('group_id')">
                        <x-form.select id="group_id" name="group_id" x-model="form.group_id" ::required="form.client_type === 'group'">
                            <option value="">Choose a group</option>
                            @foreach($groups as $group)<option value="{{ $group->id }}" :disabled="! (client.groups ?? []).includes('{{ $group->id }}')" :hidden="! (client.groups ?? []).includes('{{ $group->id }}')">{{ $group->name }}</option>@endforeach
                        </x-form.select>
                    </x-field>
                    <p class="form-help" x-show="form.client_id && ! (client.groups ?? []).length">This client is not in any group yet.</p>
                </div>
            </div>
        </x-section>

        <x-section icon="ph-money-wavy" title="Loan">
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <x-field label="Product" name="product_id" required :error="$errors->first('product_id')">
                        <x-form.select id="product_id" :name="$isNew ? 'product_id' : null" x-model="form.product_id" @change="preview()" required :disabled="! $isNew">
                            <option value="">Choose a product</option>
                            @foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}, {{ (float) $product->interest_rate }}% {{ $product->interest_method === 'flat' ? 'flat' : 'declining balance' }}</option>@endforeach
                        </x-form.select>
                    </x-field>
                    <p class="form-help" x-show="product.unit" x-text="limits()"></p>
                </div>
                <x-field label="Amount (TZS)" name="applied_amount" required :error="$errors->first('applied_amount')"><x-form.input type="number" id="applied_amount" name="applied_amount" min="1000" step="any" x-model="form.amount" @input.debounce.400ms="preview()" required /></x-field>
                <div x-show="product.sales" x-cloak><x-field label="Sales in a month (TZS)" name="expected_sales" required :error="$errors->first('expected_sales')"><x-form.input type="number" id="expected_sales" name="expected_sales" min="1" step="any" x-model="form.expected_sales" @input.debounce.400ms="preview()" ::required="!! product.sales" ::disabled="! product.sales" /></x-field><p class="form-help" x-text="product.sales + '% of the sales repays the loan' + (schedule ? ', in ' + schedule.rows.length + ' installments.' : '.')"></p></div>
                <div x-show="! product.sales"><label class="form-label" for="tenor">Tenure (<span x-text="product.unit ?? 'months'"></span>) <span class="req">*</span></label><x-form.input type="number" id="tenor" name="tenor" min="1" x-model="form.tenor" @input.debounce.400ms="preview()" ::required="! product.sales" ::disabled="!! product.sales" />@error('tenor')<p class="form-error">{{ $message }}</p>@enderror</div>
                <x-field label="Application date" name="application_date" :error="$errors->first('application_date')"><x-form.input type="date" id="application_date" name="application_date" max="{{ today()->toDateString() }}" :value="old('application_date', $loan->application_date?->toDateString())" /></x-field>
                <x-field label="Sector" name="sector_id"><x-form.select id="sector_id" name="sector_id" x-model="form.sector_id"><option value="">Choose</option>@foreach($sectors as $sector)<option value="{{ $sector->id }}">{{ $sector->name }}</option>@endforeach</x-form.select></x-field>
                <div class="sm:col-span-2"><x-field label="Purpose" name="purpose" :error="$errors->first('purpose')"><x-form.input id="purpose" name="purpose" maxlength="255" :value="old('purpose', $loan->purpose)" placeholder="Stock for the shop" /></x-field></div>
            </div>
        </x-section>

        <div x-show="(client.loans ?? []).length || form.refinances_loan_id" x-cloak>
            <x-section icon="ph-arrows-merge" title="Top-up" subtitle="Clear a running loan with this one">
                <x-field label="Loan to clear" name="refinances_loan_id" :error="$errors->first('refinances_loan_id')" hint="What is still owed on it is kept back when this loan is paid out, and the client receives the rest.">
                    <x-form.select id="refinances_loan_id" name="refinances_loan_id" x-model="form.refinances_loan_id">
                        <option value="">None, this is a separate loan</option>
                        <template x-for="open in client.loans ?? []" :key="open.id"><option :value="open.id" x-text="open.label" :selected="open.id === form.refinances_loan_id"></option></template>
                    </x-form.select>
                </x-field>
            </x-section>
        </div>

        <x-section icon="ph-scales" title="Ability to repay" subtitle="Saved on the client's file too">
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><x-field label="Where the repayments come from" name="repayment_source"><x-form.input id="repayment_source" name="repayment_source" maxlength="255" :value="old('repayment_source', $loan->repayment_source)" placeholder="Salary, shop sales, harvest" /></x-field></div>
                <x-field label="Monthly income (TZS)" name="monthly_income" :error="$errors->first('monthly_income')"><x-form.input type="number" id="monthly_income" name="monthly_income" min="0" step="any" x-model="form.monthly_income" /></x-field>
                <x-field label="Monthly living costs (TZS)" name="monthly_expenses" :error="$errors->first('monthly_expenses')"><x-form.input type="number" id="monthly_expenses" name="monthly_expenses" min="0" step="any" x-model="form.monthly_expenses" /></x-field>
                <x-field label="Paid each month on other loans (TZS)" name="other_installments" :error="$errors->first('other_installments')"><x-form.input type="number" id="other_installments" name="other_installments" min="0" step="any" x-model="form.other_installments" /></x-field>
            </div>
        </x-section>

        <x-section icon="ph-handshake" title="Guarantors">
            <div class="space-y-4">
                @include('loans._guarantor', ['slot' => 'guarantor1', 'label' => 'First guarantor'])
                @include('loans._guarantor', ['slot' => 'guarantor2', 'label' => 'Second guarantor'])
            </div>
        </x-section>

        @if($isNew)
            <x-section icon="ph-warehouse" title="Collateral">
                <div class="space-y-3">
                    <template x-for="(item, index) in collaterals" :key="item.key">
                        <div class="grid sm:grid-cols-[1fr_1.6fr_1fr_auto] gap-3 items-end">
                            <div><label class="form-label" :for="'c_type' + index">Type</label><x-form.select ::id="'c_type' + index" ::name="`collaterals[${index}][collateral_type_id]`" x-model="item.collateral_type_id" required><option value="">Choose</option>@foreach($collateralTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</x-form.select></div>
                            <div><label class="form-label" :for="'c_text' + index">Description</label><x-form.input ::id="'c_text' + index" ::name="`collaterals[${index}][description]`" x-model="item.description" maxlength="500" required /></div>
                            <div><label class="form-label" :for="'c_value' + index">Value (TZS)</label><x-form.input type="number" min="1" step="any" ::id="'c_value' + index" ::name="`collaterals[${index}][value]`" x-model="item.value" required /></div>
                            <button type="button" class="kade-icon-btn kade-icon-btn-red mb-1" aria-label="Remove collateral" @click="collaterals.splice(index, 1)"><i class="ph ph-trash"></i></button>
                        </div>
                    </template>
                    @error('collaterals.*')<p class="form-error">{{ $message }}</p>@enderror
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="collaterals.length < 10" @click="collaterals.push({ key: Date.now(), collateral_type_id: '', description: '', value: '' })"><i class="ph ph-plus"></i> Add collateral</button>
                </div>
            </x-section>

            <x-section icon="ph-folder-open" title="Documents" subtitle="PDF, Word or photo, at most {{ round(Document::maxKilobytes() / 1024, 1) }} MB each">
                <div class="space-y-3" x-ref="files">
                    <template x-for="(item, index) in documents" :key="item">
                        <div class="grid sm:grid-cols-[1fr_1.6fr_auto] gap-3 items-end">
                            <div><label class="form-label" :for="'d_type' + index">Type</label><x-form.select ::id="'d_type' + index" ::name="`documents[${index}][type]`" required>@foreach(Document::LOAN_TYPES as $type)<option>{{ $type }}</option>@endforeach</x-form.select></div>
                            <div><label class="form-label" :for="'d_file' + index">File</label><x-form.input type="file" ::id="'d_file' + index" ::name="`documents[${index}][file]`" accept=".{{ str_replace(',', ',.', Document::FILES) }}" required /></div>
                            <button type="button" class="kade-icon-btn kade-icon-btn-red mb-1" aria-label="Remove document" @click="documents.splice(index, 1)"><i class="ph ph-trash"></i></button>
                        </div>
                    </template>
                    <p class="form-error" x-show="fileProblem" x-text="fileProblem"></p>
                    @error('documents.*')<p class="form-error">{{ $message }}</p>@enderror
                    @if($errors->any())<p class="form-help">Choose the files again: the browser does not keep them after an error.</p>@endif
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="documents.length < 10" @click="documents.push(Date.now())"><i class="ph ph-plus"></i> Add document</button>
                </div>
            </x-section>
        @endif

        <x-section icon="ph-hand-deposit" title="Payout and follow-up">
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Pay the loan by" name="payout_method"><x-form.select id="payout_method" name="payout_method" x-model="form.payout_method" @change="suggestAccount()"><option value="">Not decided</option><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></x-field>
                <div x-show="['Bank', 'Mobile_Money'].includes(form.payout_method)"><label class="form-label" for="payout_account" x-text="form.payout_method === 'Bank' ? 'Bank and account number' : 'Mobile Money number'"></label><x-form.input id="payout_account" name="payout_account" maxlength="255" x-model="form.payout_account" /></div>
                <x-field label="Loan officer" name="loan_officer_id"><x-form.select id="loan_officer_id" name="loan_officer_id"><option value="">Choose</option>@foreach($officers as $officer)<option value="{{ $officer->id }}" @selected(old('loan_officer_id', $loan->loan_officer_id) == $officer->id)>{{ $officer->name ?? $officer->email }}</option>@endforeach</x-form.select></x-field>
                <x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">Choose</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id', $loan->branch_id) == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
                @if($originators->isNotEmpty())<x-field label="Brought by" name="originator_id"><x-form.select id="originator_id" name="originator_id"><option value="">Nobody</option>@foreach($originators as $one)<option value="{{ $one->id }}" @selected(old('originator_id', $loan->originator_id) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>@endif
                <div class="sm:col-span-2"><x-field label="Notes" name="notes"><x-form.textarea id="notes" name="notes" rows="3">{{ old('notes', $loan->notes) }}</x-form.textarea></x-field></div>
            </div>
        </x-section>

        </x-steps>

        <section class="card" x-show="schedule" x-cloak>
            <div class="card-header"><h2 class="font-semibold">Repayment schedule</h2></div>
            <div class="overflow-auto max-h-80 [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead class="sticky top-0"><tr><th>No.</th><th class="text-right">Principal</th><th class="text-right">Interest</th><th class="text-right">To pay</th><th class="text-right">Balance</th></tr></thead>
                    <tbody>
                        <template x-for="row in schedule?.rows ?? []" :key="row.no">
                            <tr><td x-text="row.no"></td><td class="text-right tabular-nums" x-text="money(row.principal)"></td><td class="text-right tabular-nums" x-text="money(row.interest)"></td><td class="text-right tabular-nums font-semibold" x-text="money(row.total)"></td><td class="text-right tabular-nums" x-text="money(row.balance)"></td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <aside class="space-y-4 lg:sticky lg:top-24">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Summary</h2></div>
            <div class="card-body text-sm space-y-2.5">
                <p class="text-red-700" x-show="problem" x-text="problem"></p>
                <p class="text-gray-600" x-show="! schedule && ! problem">Choose a product, amount and tenure to see the figures.</p>
                <template x-if="schedule">
                    <div class="space-y-2.5">
                        <template x-for="[label, value] in [['Amount', money(form.amount)], ['Interest', money(schedule.total_interest)], ['To repay in all', money(schedule.total_repayable)], ['Fees kept at payout', money(form.amount - schedule.net_disbursement)], ['Handed to the client', money(schedule.net_disbursement)], ['Highest installment', money(highest())], ['Interest a year', schedule.nominal_rate + '%' + (schedule.effective_rate !== null ? ', ' + schedule.effective_rate + '% with fees' : '')]]" :key="label">
                            <div class="flex justify-between gap-3"><span class="text-gray-600" x-text="label"></span><span class="font-semibold tabular-nums text-right" x-text="value"></span></div>
                        </template>
                    </div>
                </template>
                <template x-if="form.monthly_income !== ''">
                    <div class="pt-3 mt-3 border-t border-gray-200 space-y-2.5">
                        <div class="flex justify-between gap-3"><span class="text-gray-600">Left each month</span><span class="font-semibold tabular-nums" x-text="money(capacity())"></span></div>
                        <template x-if="schedule">
                            <p class="rounded-lg px-3 py-2" :class="monthly() > capacity() ? 'bg-red-50 text-red-800' : 'bg-green-50 text-green-800'" x-text="monthly() > capacity() ? 'The installments take TZS ' + money(monthly()) + ' a month, more than what is left.' : 'The installments take TZS ' + money(monthly()) + ' a month, ' + Math.round(monthly() / capacity() * 100) + '% of what is left.'"></p>
                        </template>
                    </div>
                </template>
            </div>
        </section>

        <section class="card" x-show="form.client_id" x-cloak>
            <div class="card-header"><h2 class="font-semibold">Credit score</h2></div>
            <div class="card-body text-sm">
                <p class="text-gray-600" x-show="scoring">Working it out...</p>
                <p class="text-gray-600" x-show="! scoring && ! score">No score for this client.</p>
                <template x-if="! scoring && score">
                    <div class="space-y-3">
                        <div class="flex items-baseline justify-between"><span class="text-2xl font-semibold tabular-nums" x-text="score.score + ' / 100'"></span><span class="badge badge-blue" x-text="score.rating.replace(/_/g, ' ')"></span></div>
                        <p x-text="score.recommendation"></p>
                        <template x-for="flag in score.flags ?? []" :key="flag"><p class="rounded-lg px-3 py-2 bg-red-50 text-red-800" x-text="flag"></p></template>
                        <template x-for="factor in score.factors" :key="factor.key">
                            <div><div class="flex justify-between gap-3"><span x-text="factor.label"></span><span class="tabular-nums text-gray-600" x-text="factor.points === null ? 'Not known' : factor.points + '/' + factor.max"></span></div><div class="progress mt-1"><div class="progress-fill" :style="`width:${factor.max ? factor.points / factor.max * 100 : 0}%;background:#6E72A8`"></div></div></div>
                        </template>
                    </div>
                </template>
            </div>
        </section>
    </aside>
</form>
@endsection

@push('scripts')
<script>
    function loanApplication() {
        const clients = @js($clientFacts), products = @js($productFacts);
        const limit = { file: {{ Document::maxKilobytes() }} * 1024, all: {{ Document::maxRequestKilobytes() }} * 1024 };

        return {
            form: @js($form), schedule: null, problem: null, score: null, scoring: false, fileProblem: null,
            collaterals: @js(collect(old('collaterals', []))->values()->map(fn ($item, $index) => ['key' => $index] + (array) $item)),
            documents: [],

            get client() { return clients[this.form.client_id] ?? {}; },
            get product() { return products[this.form.product_id] ?? {}; },

            init() {
                if (this.form.client_id) { this.clientChosen(false); }
                this.preview();
            },

            money(value) { return Math.round(Number(value) || 0).toLocaleString(); },
            highest() { return Math.max(0, ...this.schedule.rows.map(row => Number(row.total))); },
            monthly() { return this.highest() * ({ weeks: 52 / 12, days: 365 / 12 }[this.product.unit] ?? 1); },
            capacity() { return (Number(this.form.monthly_income) || 0) - (Number(this.form.monthly_expenses) || 0) - (Number(this.form.other_installments) || 0); },

            limits() {
                const p = this.product, parts = [];
                if (p.min || p.max) { parts.push('TZS ' + (p.min ? this.money(p.min) : '1,000') + (p.max ? ' to ' + this.money(p.max) : ' and up')); }
                parts.push(p.shortest + (p.longest ? ' to ' + p.longest : ' or more') + ' ' + p.unit);
                if (p.guarantors) { parts.push(p.guarantors + ' guarantor(s) required'); }
                if (p.collateral) { parts.push('collateral required'); }
                return parts.join(' | ');
            },

            clientChosen(changed = true) {
                // What the client's file already says; answers typed for this client stay.
                if (changed || this.form.monthly_income === '') { this.form.monthly_income = String(this.client.income ?? ''); }
                if (changed || this.form.monthly_expenses === '') { this.form.monthly_expenses = String(this.client.expenses ?? ''); }
                if (changed || this.form.sector_id === '') { this.form.sector_id = this.client.sector ?? ''; }
                if (changed) { this.form.group_id = ''; this.form.refinances_loan_id = ''; this.form.payout_account = ''; this.suggestAccount(); }
                this.loadScore();
            },

            suggestAccount() {
                const known = { Bank: this.client.bank, Mobile_Money: this.client.phone }[this.form.payout_method] ?? '';
                if (! this.form.payout_account || Object.values(this.client).includes(this.form.payout_account)) { this.form.payout_account = known; }
            },

            async loadScore() {
                this.score = null;
                if (! this.form.client_id) { return; }
                this.scoring = true;
                try {
                    const data = await (await fetch('{{ route('credit.assess') }}?' + new URLSearchParams({ client_id: this.form.client_id }))).json();
                    this.score = data.ok ? data : null;
                } catch (error) { console.error(error); } finally { this.scoring = false; }
            },

            async preview() {
                if (! this.form.product_id || ! this.form.amount || ! (this.product.sales ? this.form.expected_sales : this.form.tenor)) { this.schedule = null; return; }
                try {
                    const data = await (await fetch('{{ route('loans.schedule-preview') }}?' + new URLSearchParams({ product_id: this.form.product_id, applied_amount: this.form.amount, tenor: this.form.tenor, expected_sales: this.form.expected_sales }), { headers: { Accept: 'application/json' } })).json();
                    this.schedule = data.ok ? data : null;
                    this.problem = data.ok ? null : (data.message ?? null);
                } catch (error) { console.error(error); }
            },

            checkFiles(event) {
                const files = [...(this.$refs.files?.querySelectorAll('input[type=file]') ?? [])].flatMap(input => [...input.files]);
                const big = files.find(file => file.size > limit.file);
                const total = files.reduce((sum, file) => sum + file.size, 0);
                this.fileProblem = big ? big.name + ' is too large.' : (total > limit.all * 0.95 ? 'The files are too large together. Add some of them later on the loan page.' : null);
                if (this.fileProblem) { event.preventDefault(); this.$refs.files.scrollIntoView({ block: 'center' }); }
            },
        };
    }
</script>
@endpush
