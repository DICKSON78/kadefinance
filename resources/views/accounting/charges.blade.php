@extends('layouts.app')

@section('title', 'Charges - FedhaDesk')

@section('content')
@php
    $blank = ['id' => '', 'name' => '', 'code' => '', 'charge_type' => 'flat', 'amount' => '', 'percentage' => '', 'collection_type' => 'disbursement', 'module' => 'loan', 'product_id' => '', 'income_account_id' => '', 'savings_product_id' => '', 'due_day' => '1', 'due_month' => '1', 'is_penalty' => '0', 'is_active' => '1', 'description' => ''];
    $form = old('code') !== null ? array_map('strval', array_merge($blank, array_intersect_key(old(), $blank))) : $blank;
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<div x-data="{ charge: @js($form), blank: @js($blank), open(charge) { this.charge = { ...this.blank, ...charge }; openModal('chargeForm'); } }">
    <x-page-head title="Charges" subtitle="Extra fees on loans and savings accounts">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" @click="open({})"><i class="ph ph-plus"></i> Add charge</button></x-slot:actions>
    </x-page-head>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-receipt" label="Charges" :value="number_format($stats['total'])" hint2="Fees and penalties set up" />
        <x-stat-card icon="ph-check-circle" label="In use" :value="number_format($stats['active'])" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all charges')" />
        <x-stat-card icon="ph-hand-deposit" label="Taken at payout" :value="number_format($charges->where('is_active', true)->where('collection_type', 'disbursement')->count())" hint2="From every new loan" />
        <x-stat-card icon="ph-warning" label="Penalties" :value="number_format($stats['penalties'])" hint2="Charged when a payment is late" />
    </div>

    <section class="card">
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Charge</th><th class="text-right">Amount</th><th>When it is taken</th><th>On</th><th>Income goes to</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($charges as $charge)
                        <tr>
                            <td><span class="font-medium">{{ $charge->name }}</span> @if($charge->is_penalty)<span class="badge badge-red ml-1">Penalty</span>@endif<span class="block text-xs text-gray-600">{{ $charge->code }}</span></td>
                            <td class="text-right tabular-nums font-semibold">{{ $charge->charge_type === 'flat' ? 'TZS '.number_format($charge->amount) : (float) $charge->percentage.'%' }}@if($charge->next_from)<span class="block text-xs font-normal text-gray-600">{{ $charge->charge_type === 'flat' ? 'TZS '.number_format($charge->next_amount) : (float) $charge->next_percentage.'%' }} from {{ $charge->next_from->format('d M Y') }}</span>@elseif($charge->starts_on?->isFuture())<span class="block text-xs font-normal text-gray-600">For savers from {{ $charge->starts_on->format('d M Y') }}</span>@endif</td>
                            <td>{{ \App\Models\Charge::WHEN[$charge->collection_type] ?? ($charge->collection_type === 'dormant' ? 'Not taken: the law forbids it' : 'When staff add it') }}</td>
                            <td>{{ ['loan' => 'Loans', 'savings' => 'Savings', 'both' => 'Loans and savings', 'client' => 'The client'][$charge->module] ?? $charge->module }}<span class="block text-xs text-gray-600">{{ $products->firstWhere('id', $charge->product_id)?->name ?? $savingsProducts->firstWhere('id', $charge->savings_product_id)?->name ?? 'All products' }}</span></td>
                            <td>{{ $coaAccounts->firstWhere('id', $charge->income_account_id)?->name ?? ($charge->is_penalty ? 'Penalty Income' : 'Processing Fee Income') }}</td>
                            <td><span class="badge badge-{{ $charge->is_active ? 'green' : 'gray' }}">{{ $charge->is_active ? 'In use' : 'Off' }}</span></td>
                            <td>
                                <div class="flex justify-end gap-1.5">
                                    <button type="button" class="kade-icon-btn kade-icon-btn-brand" title="Edit" aria-label="Edit {{ $charge->name }}"
                                            @click="open(@js(array_map(fn ($value) => is_bool($value) ? (string) (int) $value : (string) $value, $charge->only(array_keys($blank)))))"><i class="ph ph-pencil-simple"></i></button>
                                    <form method="POST" action="{{ route('accounting.charges.toggle', $charge) }}">
                                        @csrf
                                        <button type="submit" class="kade-icon-btn {{ $charge->is_active ? 'kade-icon-btn-green' : 'kade-icon-btn-gray' }}" title="{{ $charge->is_active ? 'Turn off' : 'Turn on' }}" aria-label="{{ $charge->is_active ? 'Turn off' : 'Turn on' }} {{ $charge->name }}"><i class="ph ph-toggle-{{ $charge->is_active ? 'right' : 'left' }}"></i></button>
                                    </form>
                                    <x-record-actions kind="charge" :record="$charge" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="ph-receipt" title="No charges yet" subtitle="Add one for a form, a stamp or a visit." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-modal id="chargeForm" icon="ph-receipt" title="Charge" size="lg">
        <form method="POST" action="{{ route('accounting.charges.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="id" :value="charge.id">
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="form-label" for="c_name">Name <span class="req">*</span></label><x-form.input id="c_name" name="name" x-model="charge.name" required placeholder="Application form" /></div>
                <div><label class="form-label" for="c_code">Code <span class="req">*</span></label><x-form.input id="c_code" name="code" x-model="charge.code" required placeholder="FORM" /></div>
                <div><label class="form-label" for="c_type">Kind</label><x-form.select id="c_type" name="charge_type" x-model="charge.charge_type"><option value="flat">Fixed amount</option><option value="percentage">Percentage</option></x-form.select></div>
                <div x-show="charge.charge_type === 'flat'"><label class="form-label" for="c_amount">Amount (TZS)</label><x-form.input type="number" id="c_amount" step="1" min="0" name="amount" x-model="charge.amount" /></div>
                <div x-show="charge.charge_type === 'percentage'"><label class="form-label" for="c_percentage">Percentage of the loan or balance</label><x-form.input type="number" id="c_percentage" step="0.01" min="0" name="percentage" x-model="charge.percentage" /></div>
                <div><label class="form-label" for="c_module">On</label><x-form.select id="c_module" name="module" x-model="charge.module"><option value="loan">Loans</option><option value="savings">Savings</option><option value="both">Loans and savings</option><option value="client">The client, without a loan</option></x-form.select></div>
                <div><label class="form-label" for="c_when">When it is taken</label><x-form.select id="c_when" name="collection_type" x-model="charge.collection_type">
                    @foreach(\App\Models\Charge::WHEN as $value => $label)<option value="{{ $value }}" @if($value === 'disbursement') x-show="charge.module !== 'savings'" ::disabled="charge.module === 'savings'" @elseif($value !== 'on_request') x-show="charge.module !== 'loan'" ::disabled="charge.module === 'loan'" @endif>{{ $label }}</option>@endforeach</x-form.select></div>
                <div x-show="charge.collection_type === 'yearly' && charge.module !== 'loan'"><label class="form-label" for="c_month">Month</label><x-form.select id="c_month" name="due_month" x-model="charge.due_month">@foreach(range(1, 12) as $month)<option value="{{ $month }}">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>@endforeach</x-form.select></div>
                <div x-show="['yearly', 'monthly', 'weekly', 'overdrawn'].includes(charge.collection_type) && charge.module !== 'loan'"><label class="form-label" for="c_day" x-text="charge.collection_type === 'weekly' ? 'Day of the week (1 is Monday)' : 'Day of the month'"></label><x-form.input type="number" id="c_day" name="due_day" min="1" max="31" x-model="charge.due_day" /></div>
                <div x-show="charge.module === 'savings'"><label class="form-label" for="c_savings">Savings product</label><x-form.select id="c_savings" name="savings_product_id" x-model="charge.savings_product_id"><option value="">All products</option>@foreach($savingsProducts as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</x-form.select></div>
                <div x-show="charge.module !== 'savings'"><label class="form-label" for="c_product">Loan product</label><x-form.select id="c_product" name="product_id" x-model="charge.product_id"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="c_income">Income goes to</label><x-form.select id="c_income" name="income_account_id" x-model="charge.income_account_id"><option value="">The usual income account</option>@foreach($coaAccounts->where('type', 'Income') as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="c_penalty">Is it a penalty?</label><x-form.select id="c_penalty" name="is_penalty" x-model="charge.is_penalty"><option value="0">No</option><option value="1">Yes</option></x-form.select></div>
                <div><label class="form-label" for="c_active">In use?</label><x-form.select id="c_active" name="is_active" x-model="charge.is_active"><option value="1">Yes</option><option value="0">No</option></x-form.select></div>
            </div>
            <div><label class="form-label" for="c_description">Description</label><x-form.textarea id="c_description" name="description" rows="2" x-model="charge.description"></x-form.textarea></div>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('chargeForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save charge</button></div>
        </form>
    </x-modal>
</div>
@if($errors->any() && old('code') !== null)
    @push('scripts')<script>openModal('chargeForm')</script>@endpush
@endif
@endsection
