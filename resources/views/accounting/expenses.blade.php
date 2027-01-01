@extends('layouts.app')

@section('title', 'Expenses - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Expenses" subtitle="Rent, transport, supplies and everything else that is paid out">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addExpense')"><i class="ph ph-plus"></i> Record expense</button></x-slot:actions>
</x-page-head>

<x-period-filter :period="$period" route="accounting.expenses" :keep="['branch']">
    @if($branches->count() > 1)
        <div class="lg:w-52"><label class="form-label" for="branch">Branch</label>
            <x-form.select id="branch" name="branch"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(request('branch') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></div>
    @endif
</x-period-filter>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-receipt" label="Spent" :value="Money::short($total)" :hint2="number_format($count).' '.Str::plural('payment', $count)" />
    <x-stat-card icon="ph-chart-pie-slice" label="Most went to" :value="$byAccount->isEmpty() ? 'Nothing yet' : Money::short((float) $byAccount->first())" :hint2="$byAccount->keys()->first()" />
    <x-stat-card icon="ph-receipt-x" label="Without EFD receipt" :value="number_format($noReceipt)" hint2="TRA may refuse these costs" />
    <x-stat-card icon="ph-arrow-counter-clockwise" label="Taken back" :value="number_format($reversed)" hint2="Not counted here" />
</div>
<div class="grid xl:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card min-w-0">
        <x-list-tools :rows="$expenses" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Date</th><th>What for</th><th>Account</th><th class="text-right">Amount (TZS)</th><th></th></tr></thead>
                <tbody>
                    @forelse($expenses as $expense)
                        <tr class="{{ $expense->reversed_at ? 'opacity-60' : '' }}">
                            <td>{{ $expense->expense_date?->format('d M Y') }}</td>
                            <td class="!whitespace-normal min-w-48"><a href="{{ route('accounting.expenses.show', $expense) }}" class="font-medium hover:underline">{{ $expense->description }}</a>@if($expense->documents_count) <i class="ph ph-paperclip text-gray-500" title="{{ $expense->documents_count }} papers"></i>@endif @if($expense->spread_months > 1)<span class="badge badge-gray">{{ $expense->spread_months }} months</span>@endif
                                <span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$expense->payee, $expense->reference_no, $expense->branch?->name])) }}</span></td>
                            <td>{{ $expense->account?->name }}<span class="block text-xs text-gray-600">From {{ Str::lower(str_replace('_', ' ', $expense->payment_method)) }}</span></td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($expense->amount) }}@if($expense->tax_withheld + $expense->vat_withheld > 0)<span class="block text-xs font-normal text-gray-600">Tax kept back {{ number_format($expense->tax_withheld + $expense->vat_withheld) }}</span>@endif</td>
                            <td class="text-right">
                                @if($expense->reversed_at)
                                    <span class="badge badge-gray" title="{{ $expense->reversal_reason }}">Reversed</span>
                                @else
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('reverseExpense', @js(route('accounting.expenses.reverse', $expense)), @js($expense->description))">Reverse</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty icon="ph-receipt" title="No expenses in this period" subtitle="Record one and it is posted to the books straight away." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($expenses->hasPages())<div class="px-5 py-4">{{ $expenses->links() }}</div>@endif
    </section>
    <aside class="space-y-4">
        <section class="card p-5"><h2 class="font-semibold mb-4">By account</h2><x-share-bars :rows="$byAccount" empty="Nothing spent in this period." /></section>
    </aside>
</div>

<x-modal id="addExpense" icon="ph-receipt" title="Record expense" size="lg">
    <x-cost-form :action="route('accounting.expenses.store')" :rules="$rules" :vendors="$vendors" modal="addExpense" label="Record expense">
        <div class="sm:col-span-2"><x-field label="What for" name="description" required><x-form.input id="description" name="description" value="{{ old('description') }}" maxlength="255" required placeholder="Office rent for December" /></x-field></div>
        <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="0.01" x-model="amount" required /></x-field>
        <x-field label="Date" name="expense_date" required><x-form.input type="date" id="expense_date" name="expense_date" max="{{ today()->toDateString() }}" value="{{ old('expense_date', today()->toDateString()) }}" required /></x-field>
        <x-field label="Account" name="coa_id" required>
            <x-form.select id="expense_account" name="coa_id" required>
                <option value="">Choose an account</option>
                @foreach(['Expense' => 'Running costs', 'Liability' => 'Paying a debt'] as $type => $label)
                    <optgroup label="{{ $label }}">@foreach($accounts->get($type, []) as $account)<option value="{{ $account->id }}" @selected(old('coa_id') == $account->id)>{{ $account->name }}</option>@endforeach</optgroup>
                @endforeach
            </x-form.select></x-field>
        <x-field label="Paid from" name="payment_method" required><x-form.select id="payment_method" name="payment_method" required>@foreach(['Cash', 'Bank', 'Mobile_Money'] as $method)<option value="{{ $method }}" @selected(old('payment_method') === $method)>{{ str_replace('_', ' ', $method) }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Paid to" name="payee" :error="$errors->first('payee')"><x-form.input id="payee" name="payee" list="addExpenseKnown" maxlength="255" x-model="who" @change="meet()" /></x-field>
        <x-field label="Bank or phone reference" name="reference_no" :error="$errors->first('reference_no')"><x-form.input id="reference_no" name="reference_no" maxlength="100" value="{{ old('reference_no') }}" /></x-field>
        @error('reference_no')<label class="flex items-center gap-3 text-sm sm:col-span-2"><input type="checkbox" name="same_reference" value="1"> One payment covers both</label>@enderror
        @if($branches->isNotEmpty())<div class="sm:col-span-2"><x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">Head office</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field></div>@endif
    </x-cost-form>
</x-modal>

<x-reason-form id="reverseExpense" title="Reverse expense" />
@push('scripts')
<script>
    @if($errors->any() && old('coa_id')) openModal('addExpense'); @endif
</script>
@endpush
@endsection
