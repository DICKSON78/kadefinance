@extends('layouts.app')

@section('title', ($loan->exists ? 'Edit '.$loan->loan_no : 'Apply for loan').' - FedhaDesk')

@section('content')
@php
    use App\Models\Document;
    $isNew = ! $loan->exists;
    $form = collect(['client_id', 'product_id', 'client_type', 'group_id', 'monthly_income', 'monthly_expenses', 'other_installments', 'sector_id', 'payout_method', 'payout_provider', 'payout_account', 'payout_name', 'tenor', 'refinances_loan_id', 'expected_sales', 'gives', 'vendor_id'])
        ->mapWithKeys(fn ($field) => [$field => (string) old($field, $loan->$field)])->put('amount', (string) old('applied_amount', $loan->applied_amount ? (float) $loan->applied_amount : ''));
    $productFacts = $products->mapWithKeys(fn ($product) => [$product->id => [
        'min' => (float) $product->min_amount, 'max' => (float) $product->max_amount, 'shortest' => max(1, (int) $product->min_duration), 'longest' => (int) $product->max_duration,
        'insurance' => (float) $product->insurance_pct, 'unit' => $product->duration_unit ?? 'months', 'guarantors' => (int) $product->requires_guarantors, 'collateral' => (bool) $product->requires_collateral, 'gives' => $product->gives ?? 'Any', 'currency' => $product->currency ?? 'TZS', 'fx' => (float) ($rates[$product->currency] ?? 1), 'steps' => filled($product->cycle_limits), 'sales' => $product->is_from_sales ? (float) $product->sales_share : 0,
    ]]);
@endphp
<x-page-head :title="$isNew ? 'Apply for loan' : 'Edit application'" :subtitle="$isNew ? null : e($loan->loan_no.', '.$loan->client?->full_name)" :backUrl="$isNew ? route('loans.index') : route('loans.show', $loan)" />

<form method="POST" action="{{ $isNew ? route('loans.store') : route('loans.update', $loan) }}" enctype="multipart/form-data" x-data="loanApplication()" @submit="checkFiles($event)" @change.debounce.100ms="readGiven()" @click.debounce.100ms="readGiven()" @focus.window="refreshClient()" class="grid lg:grid-cols-3 gap-4 items-start">
    @csrf
    @unless($isNew) @method('PUT') @endunless
    @if($lead)<input type="hidden" name="lead_id" value="{{ $lead->id }}">@endif

    <div class="lg:col-span-2 space-y-4 min-w-0">
        <x-steps top :save="$isNew ? 'Submit application' : 'Save changes'" :saveIcon="$isNew ? 'ph-paper-plane-tilt' : 'ph-floppy-disk'" :drafts="$isNew" :filled="! $isNew">
        <x-section icon="ph-user" title="Borrower">
                        <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <x-field label="Client" name="client_id" required :error="$errors->first('client_id')">
                        @if($isNew)
                        <div class="relative" @click.outside="finding = false" @keydown.escape="finding = false">
                            <x-form.input icon="ph-magnifying-glass" id="client_id" type="search" autocomplete="off" role="combobox" aria-controls="borrowerList" ::aria-expanded="finding" placeholder="Name, phone, client number or ID number" x-model="search" @focus="find()" @input.debounce.250ms="find()" @keydown.enter.prevent="found[0] && choose(found[0])" />
                            <input type="text" name="client_id" x-model="form.client_id" class="sr-only" tabindex="-1" aria-hidden="true" required>
                            <ul id="borrowerList" role="listbox" class="borrower-list" x-show="finding" x-cloak>
                                <template x-for="one in found" :key="one.id"><li role="option" tabindex="0" @click="choose(one)" @keydown.enter.prevent="choose(one)"><span class="table-avatar avatar-1"><template x-if="one.photo"><img :src="one.photo" alt=""></template><template x-if="! one.photo"><span x-text="one.name[0]"></span></template></span><span class="min-w-0"><strong x-text="one.name"></strong><small x-text="[one.no, one.phone, one.work].filter(Boolean).join(', ')"></small></span></li></template>
                                <li class="is-empty" x-show="! found.length"><span class="inline-flex items-center gap-2" x-show="looking"><span class="wheel" aria-hidden="true"></span> Looking…</span><span x-show="! looking">No active client was found.</span></li>
                            </ul>
                        </div>
                        @else<x-form.input id="client_id" :value="$loan->client?->full_name.', '.$loan->client?->client_no" disabled />@endif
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

        <x-section icon="ph-camera" title="Photos and identity" subtitle="Kept with the borrower, for this loan and the next ones">
            <p class="text-sm text-gray-600" x-show="! form.client_id">Choose the client first.</p>
            <div x-show="form.client_id">
                <x-photo-field name="photo" label="Passport photo of the borrower" class="mb-5" x-bind:data-url="client.photo ?? ''" />
                @if($isNew)<div class="grid sm:grid-cols-2 gap-6">
                    @foreach(Document::AT_REGISTRATION as $field => $type)
                        @continue($field === 'employer_letter')
                        <div><template x-if="form.client_id && ! (client.papers ?? []).includes(@js($type))"><x-paper-field name="client_papers[{{ $field }}]" label="{{ $type }}" /></template>
                            <p class="flex items-center gap-2 text-sm" x-show="(client.papers ?? []).includes(@js($type))"><i class="ph ph-check-circle text-green-700 text-xl"></i> {{ $type }} is on file</p></div>
                    @endforeach
                </div>@endif
            </div>
        </x-section>

        <x-section icon="ph-coins" title="Loan">
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <x-field label="Product" name="product_id" required :error="$errors->first('product_id')">
                        <x-form.select id="product_id" :name="$isNew ? 'product_id' : null" x-model="form.product_id" @change="productChosen()" required :disabled="! $isNew">
                            <option value="">Choose a product</option>
                            @foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}, {{ (float) $product->interest_rate }}% {{ $product->interest_method === 'flat' ? 'flat' : 'declining balance' }}</option>@endforeach
                        </x-form.select>
                    </x-field>
                    <p class="form-help" x-show="product.unit" x-text="limits()"></p>
                </div>
                <div class="sm:col-span-2" x-show="form.product_id">
                    <span class="form-label">What the borrower receives</span>
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="reg-option"><input type="radio" name="gives" value="Money" x-model="form.gives" :disabled="product.gives === 'Goods'"> <i class="ph ph-coins"></i> <span>Money</span></label>
                        <label class="reg-option"><input type="radio" name="gives" value="Goods" x-model="form.gives" :disabled="product.gives === 'Money'"> <i class="ph ph-package"></i> <span>Goods, and we pay the seller</span></label>
                    </div>@error('gives')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                @if($isNew)<template x-if="product.insurance > 0"><label class="sm:col-span-2 flex items-start gap-3 rounded-xl bg-[#EEF0FA] p-4 text-sm"><input type="checkbox" name="agrees_to_cover" value="1" class="mt-0.5" @checked(old('agrees_to_cover'))><span><b class="font-semibold">The borrower agrees to our insurance, <span x-text="product.insurance"></span>% of the loan.</b> Leave it empty if they have a policy of their own, or still have to say.</span></label></template>@endif
                <template x-if="form.gives === 'Goods'"><div class="sm:col-span-2 space-y-3 rounded-lg border border-gray-200 p-4">
                    <div><label class="form-label" for="vendor_id">Seller <span class="req">*</span></label><select id="vendor_id" name="vendor_id" class="kade-input" x-model="form.vendor_id" required><option value="">Choose a seller</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}">{{ $vendor->name }}{{ $vendor->sells ? ', '.$vendor->sells : '' }}</option>@endforeach</select>
                        @error('vendor_id')<p class="form-error">{{ $message }}</p>@enderror
                        @if($vendors->isEmpty())<p class="form-help">No seller is registered yet. <a class="underline" href="{{ route('loans.vendors') }}">Add one</a> first.</p>@endif</div>
                    <template x-for="(item, index) in goods" :key="item.key"><div class="grid grid-cols-2 sm:grid-cols-[2fr_5rem_1.2fr_1.2fr_auto] gap-3 items-end">
                        <div class="col-span-2 sm:col-span-1"><label class="form-label" :for="'g_text' + index">Item</label><input class="kade-input" :id="'g_text' + index" :name="`goods[${index}][description]`" x-model="item.description" maxlength="255" required></div>
                        <div><label class="form-label" :for="'g_no' + index">Number</label><input type="number" class="kade-input" :id="'g_no' + index" :name="`goods[${index}][quantity]`" x-model="item.quantity" min="0.01" step="any" required></div>
                        <div><label class="form-label" :for="'g_price' + index">Price each</label><input type="number" class="kade-input" :id="'g_price' + index" :name="`goods[${index}][unit_price]`" x-model="item.unit_price" min="1" step="any" required></div>
                        <div><label class="form-label" :for="'g_serial' + index">Serial number</label><input class="kade-input" :id="'g_serial' + index" :name="`goods[${index}][serial_no]`" x-model="item.serial_no" maxlength="100"></div>
                        <button type="button" class="kade-icon-btn kade-icon-btn-red mb-1" aria-label="Remove item" x-show="goods.length > 1" @click="goods.splice(index, 1)"><i class="ph ph-trash"></i></button>
                    </div></template>
                    @error('goods')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="goods.length < 20" @click="addGood()"><i class="ph ph-plus"></i> Add item</button>
                        <span>All goods: <strong class="tabular-nums" x-text="'TZS ' + money(worth())"></strong></span>
                        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="worth() > 0 && Number(form.amount) !== worth()" @click="form.amount = String(worth()); preview()">Lend all of it</button></div>
                    <p class="text-red-700 text-sm" x-show="Number(form.amount) > worth() && worth() > 0">The loan cannot be more than the price of the goods.</p>
                    <p class="form-help" x-show="schedule && worth() > 0 && Number(form.amount) <= worth()" x-text="'We pay the seller TZS ' + money(schedule?.net_disbursement) + '. The borrower pays them TZS ' + money(worth() - (schedule?.net_disbursement ?? 0)) + '.'"></p>
                </div></template>
                <div x-show="foreign" x-cloak><label class="form-label" for="fx_amount">Amount (<span x-text="product.currency"></span>)</label><x-form.input type="number" id="fx_amount" min="0" step="any" x-model="fxAmount" @input.debounce.400ms="fromForeign()" /><p class="form-help" x-text="'1 ' + product.currency + ' = TZS ' + (product.fx ?? 1).toLocaleString() + '. This amount stays; the shillings follow the rate.'"></p></div>
                <x-field label="Amount (TZS)" name="applied_amount" required :error="$errors->first('applied_amount')"><x-form.input type="number" id="applied_amount" name="applied_amount" min="1000" step="any" x-model="form.amount" @input.debounce.400ms="toForeign(); preview()" required /></x-field>
                <div x-show="product.sales" x-cloak><x-field label="Sales in a month (TZS)" name="expected_sales" required :error="$errors->first('expected_sales')"><x-form.input type="number" id="expected_sales" name="expected_sales" min="1" step="any" x-model="form.expected_sales" @input.debounce.400ms="preview()" ::required="!! product.sales" ::disabled="! product.sales" /></x-field><p class="form-help" x-text="product.sales + '% of the sales repays the loan' + (schedule ? ', in ' + schedule.rows.length + ' installments.' : '.')"></p></div>
                <div x-show="! product.sales"><label class="form-label" for="tenor">Tenure (<span x-text="product.unit ?? 'months'"></span>) <span class="req">*</span></label><x-form.input type="number" id="tenor" name="tenor" min="1" x-model="form.tenor" @input.debounce.400ms="preview()" ::required="! product.sales" ::disabled="!! product.sales" />@error('tenor')<p class="form-error">{{ $message }}</p>@enderror</div>
                <x-field label="Application date" name="application_date" :error="$errors->first('application_date')"><x-form.input type="date" id="application_date" name="application_date" max="{{ today()->toDateString() }}" :value="old('application_date', $loan->application_date?->toDateString())" /></x-field>
                <x-field label="Sector" name="sector_id"><x-form.select id="sector_id" name="sector_id" x-model="form.sector_id"><option value="">Choose</option>@foreach($sectors as $sector)<option value="{{ $sector->id }}">{{ $sector->name }}</option>@endforeach</x-form.select></x-field>
                <div class="sm:col-span-2"><x-field label="Purpose" name="purpose" :error="$errors->first('purpose')"><x-form.input id="purpose" name="purpose" maxlength="255" :value="old('purpose', $loan->purpose)" placeholder="Stock for the shop" /></x-field></div>
            </div>
        </x-section>

        <div x-show="form.gives !== 'Goods' && ((client.loans ?? []).length || form.refinances_loan_id)" x-cloak>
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
                        <div class="rounded-lg border border-gray-200 p-4 space-y-3">
                        <div class="grid sm:grid-cols-[1fr_1.6fr_1fr_auto] gap-3 items-end">
                            <div><label class="form-label" :for="'c_type' + index">Type</label><x-form.select ::id="'c_type' + index" ::name="`collaterals[${index}][collateral_type_id]`" x-model="item.collateral_type_id" required><option value="">Choose</option>@foreach($collateralTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</x-form.select></div>
                            <div><label class="form-label" :for="'c_text' + index">Description</label><x-form.input ::id="'c_text' + index" ::name="`collaterals[${index}][description]`" x-model="item.description" maxlength="500" required /></div>
                            <div><label class="form-label" :for="'c_value' + index">Value (TZS)</label><x-form.input type="number" min="1" step="any" ::id="'c_value' + index" ::name="`collaterals[${index}][value]`" x-model="item.value" required /></div>
                            <button type="button" class="kade-icon-btn kade-icon-btn-red mb-1" aria-label="Remove collateral" @click="collaterals.splice(index, 1)"><i class="ph ph-trash"></i></button>
                        </div>
                            <x-paper-drop bind="`collaterals[${index}][files][]`" label="Photos of the item" />
                        </div>
                    </template>
                    @error('collaterals.*')<p class="form-error">{{ $message }}</p>@enderror
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="collaterals.length < 10" @click="collaterals.push({ key: Date.now(), collateral_type_id: '', description: '', value: '' })"><i class="ph ph-plus"></i> Add collateral</button>
                </div>
            </x-section>

            <x-section icon="ph-folder-open" title="Documents" subtitle="Letters, salary slips, statements. A photo, PDF or Word file">
                <div class="space-y-4">
                    <template x-for="(item, index) in documents" :key="item">
                        <div class="rounded-lg border border-gray-200 p-4 space-y-3">
                            <div class="flex items-end gap-3"><div class="flex-1 min-w-0"><label class="form-label" :for="'d_type' + index">What it is</label><x-form.select ::id="'d_type' + index" ::name="`documents[${index}][type]`" required>@foreach(array_diff(Document::LOAN_TYPES, [Document::AGREEMENT, 'Guarantor statement']) as $type)<option>{{ $type }}</option>@endforeach</x-form.select></div>
                                <button type="button" class="kade-icon-btn kade-icon-btn-red mb-1" aria-label="Remove document" @click="documents.splice(index, 1)"><i class="ph ph-trash"></i></button></div>
                            <x-paper-drop bind="`documents[${index}][file]`" label="The paper" :multiple="false" required />
                        </div>
                    </template>
                    @error('documents.*')<p class="form-error">{{ $message }}</p>@enderror
                    @if($errors->any())<p class="form-help">Choose the files again: the browser does not keep them after an error.</p>@endif
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="documents.length < 10" @click="documents.push(Date.now())"><i class="ph ph-plus"></i> Add document</button>
                </div>
            </x-section>
        @endif

        <x-section icon="ph-hand-deposit" title="Payout and follow-up">
            <div class="grid sm:grid-cols-2 gap-4">
                <p class="sm:col-span-2 notice notice-info" x-show="isGoods" x-cloak>The money goes to the seller, at the account registered for them.</p>
                <div x-show="! isGoods"><x-field label="The borrower receives it by" name="payout_method" required><x-form.select id="payout_method" name="payout_method" x-model="form.payout_method" @change="suggestAccount(true)" ::required="! isGoods" ::disabled="isGoods"><option value="">Choose</option><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></x-field></div>
                <div x-show="! isGoods && form.payout_method === 'Bank'" x-cloak><label class="form-label" for="payout_bank">Bank <span class="req">*</span></label><select id="payout_bank" name="payout_provider" class="kade-input" x-model="form.payout_provider" :disabled="isGoods || form.payout_method !== 'Bank'" :required="! isGoods && form.payout_method === 'Bank'">@include('partials._banks')</select></div>
                <div x-show="! isGoods && form.payout_method === 'Mobile_Money'" x-cloak><label class="form-label" for="payout_network">Network <span class="req">*</span></label><select id="payout_network" name="payout_provider" class="kade-input" x-model="form.payout_provider" :disabled="isGoods || form.payout_method !== 'Mobile_Money'" :required="! isGoods && form.payout_method === 'Mobile_Money'">@include('partials._networks')</select></div>
                <div x-show="far" x-cloak><label class="form-label" for="payout_account"><span x-text="form.payout_method === 'Bank' ? 'Account number' : 'Phone number'"></span> <span class="req">*</span></label><x-form.input id="payout_account" name="payout_account" maxlength="40" x-model="form.payout_account" ::required="far" ::disabled="! far" /></div>
                <div x-show="far" x-cloak><label class="form-label" for="payout_name">Name on the account <span class="req">*</span></label><x-form.input id="payout_name" name="payout_name" maxlength="120" x-model="form.payout_name" ::required="far" ::disabled="! far" /></div>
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
        @if($isNew)
        <section class="card" x-show="form.client_id" x-cloak>
            <div class="card-header"><h2 class="font-semibold">Profile of the borrower</h2></div>
            <div class="card-body profile-gap is-side" :class="profileEnough && 'is-enough'">
                <div><p><b x-text="profilePercent + '%'"></b> <span x-text="profileEnough ? 'Complete enough for a loan' : 'A loan needs ' + profileNeeded + '%'"></span></p>
                    <div class="profile-line" role="progressbar" aria-label="Profile of the borrower" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="profilePercent"><i :style="`width:${profilePercent}%`"></i></div></div>
                <ul><template x-for="part in profile" :key="part.key"><li x-show="! part.done"><i class="ph ph-circle-dashed" aria-hidden="true"></i> <span x-text="part.label"></span></li></template></ul>
                <div class="rounded-lg bg-[#F4F5FB] px-3 py-2.5 text-sm" x-show="most !== null"><p class="flex flex-wrap justify-between gap-x-3"><span class="text-gray-600">May get up to</span><strong class="tabular-nums" x-text="'TZS ' + money(most)"></strong></p><p class="form-help" x-text="stepWords"></p></div>
                <p class="rounded-lg px-3 py-2 text-sm bg-red-50 text-red-800" x-show="profileEnough && stopped" x-text="stopped"></p>
                <p class="rounded-lg px-3 py-2 text-sm bg-amber-50 text-amber-900" x-show="! stopped && most !== null && ! product.steps && Number(form.amount) > most">Above the step. Only a director can approve it, with a reason.</p>
                @can('clients.manage')<a :href="client.editUrl" target="_blank" class="kade-btn kade-btn-outline kade-btn-sm" x-show="profilePercent < 100"><i class="ph ph-pencil-simple"></i> Complete the profile</a>@endcan
            </div>
        </section>
        @endif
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
                <div class="text-gray-600" x-show="scoring"><p class="flex items-center gap-2"><span class="wheel" aria-hidden="true"></span> Working it out…</p></div>
                <p class="text-gray-600" x-show="! scoring && ! score">No score for this client.</p>
                <template x-if="! scoring && score">
                    <div class="space-y-3">
                        <div class="flex items-baseline justify-between"><span class="text-2xl font-semibold tabular-nums" x-text="score.score + ' / 100'"></span><span class="badge" :class="/high/i.test(score.rating) ? 'badge-red' : (/medium/i.test(score.rating) ? 'badge-amber' : 'badge-green')" x-text="score.rating.replace(/_/g, ' ')"></span></div>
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
        const products = @js($productFacts);
        const limit = { file: {{ Document::maxKilobytes() }} * 1024, all: {{ Document::maxRequestKilobytes() }} * 1024 };

        return {
            form: @js($form), schedule: null, problem: null, score: null, scoring: false, fileProblem: null,
            collaterals: @js(collect(old('collaterals', []))->values()->map(fn ($item, $index) => ['key' => $index] + (array) $item)),
            documents: [], goods: @js(collect(old('goods', $loan->exists ? $loan->goods->map->only(['description', 'quantity', 'unit_price', 'serial_no'])->all() : []))->values()->map(fn ($item, $index) => ['key' => $index] + (array) $item)),

            clients: @js((object) $borrowers->all()), search: '', found: [], finding: false, looking: false,
            get client() { return this.clients[this.form.client_id] ?? {}; },

            // How much this borrower may get: the same rules as app/Services/LoanLadder.php.
            ladder: @js($ladder),
            get isComplete() { return this.profilePercent >= this.ladder.complete; },
            get most() {
                const step = this.client.step;
                if (! step) { return null; }
                const most = this.isComplete ? step.raised : step.steady;
                return most === null ? null : Number(step.new ? Math.max(most, this.product.min || 0) : most);
            },
            get stepWords() {
                const step = this.client.step;
                if (! step || this.most === null) { return ''; }
                if (step.new) { return this.isComplete ? 'A new borrower starts here and climbs by paying on time.' : 'A new borrower starts here. A complete profile raises it.'; }
                if (! this.isComplete) { return 'The same as before. A larger loan needs a profile of ' + this.ladder.complete + '%.'; }
                return step.paysWell ? 'One step up, because the last loan was repaid on time.' : 'The same as before, until a loan is repaid on time.';
            },
            // Why it cannot be given at all; anything else is for the director to decide.
            get stopped() {
                const step = this.client.step;
                if (! step) { return null; }
                if (! this.profileEnough) { return `The profile of ${this.client.name} is ${this.profilePercent}% complete. A loan needs ${this.profileNeeded}%. Still missing: ${this.profile.filter(part => ! part.done).map(part => part.label).join(', ')}.`; }
                const open = (this.client.open ?? []).find(one => one.id !== String(this.form.refinances_loan_id) && (this.ladder.repeat === 'any' || (this.ladder.repeat === 'product' && one.product === String(this.form.product_id))));
                if (open) { return `${this.client.name} already has loan ${open.no}${this.ladder.repeat === 'product' ? ' of this kind' : ''}. Finish it first, or clear it with the new loan.`; }
                return ! step.new && ! this.isComplete && Number(this.form.amount) > step.last ? `A larger loan needs a profile of ${this.ladder.complete}%. ${this.client.name} may get TZS ${this.money(step.last)} at most, as before.` : null;
            },
            // What is on file, and what this form adds to it.
            given: {}, profileNeeded: {{ $profileNeeded }}, mayFile: @js(auth()->user()->can('clients.manage')),
            get profile() {
                const given = { ...this.given, income: Number(this.form.monthly_income) > 0, work: Boolean(this.form.sector_id) };
                return Object.entries(this.client.profile ?? {}).map(([key, part]) => ({ key, label: part.label, done: part.done || Boolean(given[key]) }));
            },
            get profilePercent() { return this.profile.length ? Math.floor(this.profile.filter(part => part.done).length / this.profile.length * 100) : 0; },
            get profileEnough() { return this.profilePercent >= this.profileNeeded; },
            readGiven() {
                const has = name => Boolean(this.$root.querySelector(`input[type=file][name="${name}"]`)?.files.length);
                this.given = { photo: has('photo'), id_picture: this.mayFile && has('client_papers[id_front]') };
            },
            // Back from completing the profile in another tab: read it again.
            async refreshClient() {
                const id = this.form.client_id;
                if (! this.client.profile || this.profilePercent === 100) { return; }
                try {
                    const [fresh] = await (await fetch('{{ route('loans.borrowers') }}?' + new URLSearchParams({ id }), { headers: { Accept: 'application/json' } })).json();
                    if (fresh) { this.clients[id] = fresh; }
                } catch (error) { console.error(error); }
            },

            async find() {
                const text = this.search === this.label(this.client) ? '' : this.search.trim();
                this.finding = this.looking = true;
                try {
                    const answer = await (await fetch('{{ route('loans.borrowers') }}?' + new URLSearchParams({ q: text }), { headers: { Accept: 'application/json' } })).json();
                    if (text === (this.search === this.label(this.client) ? '' : this.search.trim())) { this.found = answer; }
                } catch (error) { console.error(error); } finally { this.looking = false; }
            },
            label(one) { return one.id ? one.name + ', ' + one.no : ''; },
            choose(one) {
                this.clients[one.id] = one;
                this.form.client_id = one.id;
                this.search = this.label(one);
                this.finding = false;
                this.clientChosen();
            },

            get product() { return products[this.form.product_id] ?? {}; },
            fxAmount: '',
            get foreign() { return this.product.currency && this.product.currency !== 'TZS'; },
            toForeign() { this.fxAmount = this.foreign && Number(this.form.amount) ? String(+(Number(this.form.amount) / this.product.fx).toFixed(this.product.fx >= 100 ? 2 : 0)) : ''; },
            fromForeign() { this.form.amount = Number(this.fxAmount) ? String(Math.round(Number(this.fxAmount) * this.product.fx)) : ''; this.preview(); },
            get isGoods() { return this.form.gives === 'Goods'; },
            get far() { return ! this.isGoods && ['Bank', 'Mobile_Money'].includes(this.form.payout_method); },
            addGood() { this.goods.push({ key: Date.now(), description: '', quantity: 1, unit_price: '', serial_no: '' }); },
            worth() { return this.goods.reduce((sum, item) => sum + (Number(item.quantity) || 0) * (Number(item.unit_price) || 0), 0); },
            productChosen() {
                if (this.product.gives && this.product.gives !== 'Any') { this.form.gives = this.product.gives; }
                this.toForeign();
                this.preview();
            },

            init() {
                this.form.gives = this.form.gives || 'Money';
                if (! this.goods.length) { this.addGood(); }
                if (this.product.gives && this.product.gives !== 'Any') { this.form.gives = this.product.gives; }
                if (this.form.client_id) { this.search = this.label(this.client); this.clientChosen(false); }
                this.toForeign();
                this.preview();
            },

            money(value) { return Math.round(Number(value) || 0).toLocaleString(); },
            highest() { return Math.max(0, ...this.schedule.rows.map(row => Number(row.total))); },
            monthly() { return this.highest() * ({ fortnights: 26 / 12, weeks: 52 / 12, days: 365 / 12 }[this.product.unit] ?? 1); },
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

            // What the client's file knows about where they receive money; what was typed for this client stays.
            suggestAccount(changed = false) {
                if (! changed && this.form.payout_account) { return; }
                const phone = this.form.payout_method === 'Mobile_Money', far = phone || this.form.payout_method === 'Bank';
                this.form.payout_provider = (far && (phone ? this.client.network : this.client.bankCode)) || '';
                this.form.payout_account = (far && (phone ? this.client.phone : this.client.bankAccount)) || '';
                this.form.payout_name = (far && this.client.name) || '';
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
                this.readGiven();
                if (@js($isNew) && this.stopped) {
                    event.preventDefault();
                    showResult(this.stopped, 'error', { title: 'This loan cannot be asked for yet' });
                    return;
                }
                const files = [...event.target.querySelectorAll('input[type=file]')].flatMap(input => [...input.files]);
                const big = files.find(file => file.size > limit.file);
                const total = files.reduce((sum, file) => sum + file.size, 0);
                const problem = big ? big.name + ' is too large.' : (total > limit.all * 0.95 ? 'The files are too large together. Add some of them later on the loan page.' : null);
                if (problem) { event.preventDefault(); window.showToast(problem, 'error'); }
            },
        };
    }
</script>
@endpush
