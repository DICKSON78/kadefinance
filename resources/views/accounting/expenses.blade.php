@extends('layouts.app')

@section('title', 'Expenses - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Expenses" subtitle="Rent, salaries, tax and everything else that is paid out">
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
    <x-stat-card icon="ph-calculator" label="Average payment" :value="Money::short($count > 0 ? $total / $count : 0)" hint2="What one payment costs" />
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
                            <td class="!whitespace-normal min-w-48"><span class="font-medium">{{ $expense->description }}</span>
                                <span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$expense->payee, $expense->reference_no, $expense->branch?->name])) }}</span></td>
                            <td>{{ $expense->account?->name }}<span class="block text-xs text-gray-600">From {{ Str::lower(str_replace('_', ' ', $expense->payment_method)) }}</span></td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($expense->amount) }}</td>
                            <td class="text-right">
                                @if($expense->reversed_at)
                                    <span class="badge badge-gray" title="{{ $expense->reversal_reason }}">Reversed</span>
                                @else
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="reverseExpense(@js(route('accounting.expenses.reverse', $expense)), @js($expense->description))">Reverse</button>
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
    <form method="POST" action="{{ route('accounting.expenses.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="description">What for <span class="req">*</span></label><x-form.input id="description" name="description" value="{{ old('description') }}" required placeholder="Office rent for December" /></div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label" for="amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="amount" name="amount" min="1" step="0.01" value="{{ old('amount') }}" required /></div>
            <div><label class="form-label" for="expense_date">Date <span class="req">*</span></label><x-form.input type="date" id="expense_date" name="expense_date" max="{{ today()->toDateString() }}" value="{{ old('expense_date', today()->toDateString()) }}" required /></div>
            <div><label class="form-label" for="expense_account">Account <span class="req">*</span></label>
                <x-form.select id="expense_account" name="coa_id" required>
                    <option value="">Choose an account</option>
                    @foreach(['Expense' => 'Running costs', 'Liability' => 'Paying a debt (tax, salaries, loans)'] as $type => $label)
                        <optgroup label="{{ $label }}">@foreach($accounts->get($type, []) as $account)<option value="{{ $account->id }}" @selected(old('coa_id') == $account->id)>{{ $account->name }}</option>@endforeach</optgroup>
                    @endforeach
                </x-form.select></div>
            <div><label class="form-label" for="payment_method">Paid from <span class="req">*</span></label>
                <x-form.select id="payment_method" name="payment_method" required>@foreach(['Cash', 'Bank', 'Mobile_Money'] as $method)<option value="{{ $method }}" @selected(old('payment_method') === $method)>{{ str_replace('_', ' ', $method) }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="payee">Paid to</label><x-form.input id="payee" name="payee" value="{{ old('payee') }}" /></div>
            <div><label class="form-label" for="reference_no">Receipt number</label><x-form.input id="reference_no" name="reference_no" value="{{ old('reference_no') }}" /></div>
            @if($branches->isNotEmpty())
                <div class="sm:col-span-2"><label class="form-label" for="branch_id">Branch</label>
                    <x-form.select id="branch_id" name="branch_id"><option value="">Head office</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></div>
            @endif
        </div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addExpense')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Record expense</button></div>
    </form>
</x-modal>

<x-modal id="reverseExpense" icon="ph-arrow-counter-clockwise" title="Reverse expense" subtitle="A correcting journal is posted with today's date">
    <form method="POST" class="space-y-4">
        @csrf
        <p class="text-sm font-medium" data-name></p>
        <div><label class="form-label" for="reason">Reason <span class="req">*</span></label><x-form.textarea id="reason" name="reason" rows="2" required></x-form.textarea></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('reverseExpense')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Reverse</button></div>
    </form>
</x-modal>
@push('scripts')
<script>
    function reverseExpense(url, name) {
        const form = document.querySelector('#reverseExpense form');
        form.action = url;
        form.querySelector('[data-name]').textContent = name;
        openModal('reverseExpense');
    }
    @if($errors->any() && old('coa_id')) openModal('addExpense'); @endif
</script>
@endpush
@endsection
