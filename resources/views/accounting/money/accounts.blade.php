@extends('layouts.app')
@section('title', 'Money accounts - FedhaDesk')
@section('content')
@php
    use App\Models\MoneyMove; use App\Support\Money; use App\Support\MoneyPlaces;
    $open = $accounts->filter->isOpen();
    $byKind = fn (string $kind) => $accounts->where('kind', $kind)->sum(fn ($account) => $held[$account->coa_id] ?? 0);
    $icons = ['Cash' => 'ph-money', 'Bank' => 'ph-bank', 'Mobile_Money' => 'ph-device-mobile'];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Money accounts" subtitle="Every bank account, phone line and cash box, each with its own books" back="1" backUrl="{{ route('accounting.money') }}">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('newPlace')"><i class="ph ph-plus"></i> New account</button><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('moveBetween')"><i class="ph ph-swap"></i> Move</button><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('moneyOut')"><i class="ph ph-arrow-up-right"></i> Take out</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('moneyIn')"><i class="ph ph-arrow-down-left"></i> Put money in</button></x-slot:actions>
</x-page-head>
<x-stat-cards :cards="[
    ['ph-vault', 'Money we hold', Money::short(array_sum($held)), 'In '.$open->count().' open accounts'],
    ['ph-bank', 'At banks', Money::short($byKind('Bank')), $open->where('kind', 'Bank')->count().' '.Str::plural('account', $open->where('kind', 'Bank')->count())],
    ['ph-device-mobile', 'On phones', Money::short($byKind('Mobile_Money')), $open->where('kind', 'Mobile_Money')->count().' '.Str::plural('line', $open->where('kind', 'Mobile_Money')->count())],
    ['ph-money', 'In cash', Money::short($byKind('Cash')), 'Tills and safes'],
]" />
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Accounts</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-vault">Account</th><th data-mark="ph-bank">Bank or network</th><th data-mark="ph-hash">Number</th><th>Branch</th><th class="text-right">Holds (TZS)</th><th>Checked up to</th><th></th></tr></thead><tbody>
    @foreach($accounts as $account)<tr><td><span class="font-medium">{{ $account->name }}</span> @if($account->is_main)<span class="badge badge-brand">Main</span>@endif @unless($account->isOpen())<span class="badge badge-gray">Closed</span>@endunless<span class="block text-xs text-gray-600">{{ $account->coa?->code }}{{ $account->float_limit ? ', petty cash of '.$account->keeper?->name.' up to '.number_format($account->float_limit) : '' }}</span></td>
        <td>{{ $account->place() }}</td><td>{{ $account->account_number ?: '—' }}</td><td>{{ $account->branch?->name ?? 'All branches' }}</td>
        <td class="text-right tabular-nums font-semibold {{ ($held[$account->coa_id] ?? 0) < 0 ? 'text-red-700' : '' }}">{{ number_format($held[$account->coa_id] ?? 0) }}@if($account->isForeign())<span class="flex items-center justify-end gap-1.5 text-xs font-normal text-gray-600"><x-flag :currency="$account->currency" class="flag-sm" />{{ $account->currency }} {{ number_format($foreign[$account->coa_id] ?? 0, 2) }}</span>@endif</td>
        <td>{{ ($checked[$account->coa_id] ?? null)?->ended_at->format('d M Y') ?? 'Never' }}</td>
        <td><div class="flex justify-end gap-2"><a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('accounting.ledger', ['coa_id' => $account->coa_id]) }}">Statement</a>
            @if($account->isOpen() && $account->kind === 'Cash' && ! $account->is_main && ! $account->isForeign())
                @if($account->float_limit > ($held[$account->coa_id] ?? 0))<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="pettyForm('fillPetty', @js(route('accounting.money.fill', $account)), {{ $account->float_limit - ($held[$account->coa_id] ?? 0) }})">Fill up</button>@endif
                <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="pettyForm('pettyCash', @js(route('accounting.money.petty', $account)), {{ $account->float_limit ?? 'null' }}, {{ $account->keeper_id ?? 'null' }})">Petty cash</button>
            @endif
            @if($account->isOpen() && ! $account->is_main && ! $account->isForeign() && $account->kind !== 'Cash')<form method="POST" action="{{ route('accounting.money.main', $account) }}">@csrf<button class="kade-btn kade-btn-outline kade-btn-xs">Make main</button></form>@endif
            @if(! $account->is_main)<form method="POST" action="{{ route('accounting.money.state', $account) }}" @if($account->isOpen()) data-confirm="Close {{ $account->name }}? Nothing can be paid from it any more." @endif>@csrf<button class="kade-btn kade-btn-outline kade-btn-xs">{{ $account->isOpen() ? 'Close' : 'Open again' }}</button></form>@endif</div></td></tr>@endforeach
</tbody></table></div></section>
<section class="card p-5 mb-4"><form method="POST" action="{{ route('accounting.money.rule') }}" class="flex flex-wrap items-center justify-between gap-4">@csrf
    <label class="flex items-start gap-3 max-w-2xl"><input type="checkbox" name="must_be_there" value="1" class="mt-1 size-4" @checked($mustBeThere)><span><strong class="block">Money leaves only an account that has it</strong><span class="text-sm text-gray-600">No loan, expense or withdrawal goes out of an account that holds less than the amount.</span></span></label>
    <button class="kade-btn kade-btn-outline">Save</button></form></section>
<x-data-card :rows="$moves" title="Money put in, taken out and moved" :count="$moves->total()"><table class="kade-table">
    <thead><tr><th data-mark="ph-swap">Number</th><th>Date</th><th>What</th><th>From</th><th>To</th><th>Reference</th><th class="text-right">Amount (TZS)</th><th></th></tr></thead><tbody>
    @forelse($moves as $move)<tr><td class="font-medium whitespace-nowrap">{{ $move->move_no }}</td><td class="whitespace-nowrap">{{ $move->moved_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $move->creator?->name }}</span></td><td>{{ $move->describe() }}@if($move->note)<span class="block text-xs text-gray-600">{{ $move->note }}</span>@endif</td><td>{{ $move->from?->name ?? '—' }}</td><td>{{ $move->to?->name ?? '—' }}</td><td>{{ $move->reference ?? '—' }}</td><td class="text-right tabular-nums font-semibold whitespace-nowrap">{{ number_format($move->amount) }}@if($move->fee > 0)<span class="block text-xs font-normal text-gray-600">and {{ number_format($move->fee) }} cost</span>@endif</td>
        <td class="text-right">@if($move->reversed_at)<span class="badge badge-gray" title="{{ $move->reversal_reason }}">Reversed</span>@else<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#undoMove form').action = @js(route('accounting.money.reverse', $move)); openModal('undoMove')">Reverse</button>@endif</td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-vault" title="No money was put in yet" subtitle="Start with what each account holds today." /></td></tr>@endforelse
</tbody></table></x-data-card>
@if($moves->hasPages())<div class="mt-4">{{ $moves->links() }}</div>@endif

<x-modal id="newPlace" size="lg" icon="ph-vault" title="New money account" subtitle="It gets its own account in the books"><form method="POST" action="{{ route('accounting.money.open') }}" class="space-y-4" x-data="{ kind: @js(old('kind', 'Bank')), provider: @js(old('provider', '')) }">@csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Kind" name="kind" required><x-form.select id="kind" name="kind" x-model="kind" @change="provider = ''" required>@foreach(MoneyPlaces::METHODS as $value => $label)<option value="{{ $value }}">{{ $value === 'Cash' ? 'Cash box or safe' : $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Name" name="name" required><x-form.input id="name" name="name" maxlength="100" value="{{ old('name') }}" placeholder="e.g. CRDB lending account" required /></x-field>
        <div x-show="kind === 'Bank'"><label class="form-label" for="np_bank">Bank <span class="req">*</span></label><select id="np_bank" name="provider" class="kade-input" x-model="provider" :disabled="kind !== 'Bank'" :required="kind === 'Bank'">@include('partials._banks')</select></div>
        <div x-show="kind === 'Mobile_Money'" x-cloak><label class="form-label" for="np_net">Network <span class="req">*</span></label><select id="np_net" name="provider" class="kade-input" x-model="provider" :disabled="kind !== 'Mobile_Money'" :required="kind === 'Mobile_Money'">@include('partials._networks')</select></div>
        <div x-show="kind !== 'Cash'"><label class="form-label" for="np_no"><span x-text="kind === 'Bank' ? 'Account number' : 'Till, paybill or phone number'"></span> <span class="req">*</span></label><x-form.input id="np_no" name="account_number" maxlength="40" value="{{ old('account_number') }}" ::required="kind !== 'Cash'" /></div>
        <div x-show="kind !== 'Mobile_Money'"><x-field label="Currency" name="currency" :error="$errors->first('currency')"><x-form.select id="np_currency" name="currency" ::disabled="kind === 'Mobile_Money'"><option value="TZS">TZS</option>@foreach($rates as $code => $rate)<option value="{{ $code }}" @selected(old('currency') === $code)>{{ $code }}</option>@endforeach</x-form.select></x-field></div>
        <x-field label="Used by" name="branch_id"><x-form.select id="np_branch" name="branch_id"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
    </div>@include('insurer._buttons', ['modal' => 'newPlace', 'label' => 'Open the account'])</form></x-modal>
@foreach([['moneyIn', 'ph-arrow-down-left', 'Put money in', 'accounting.money.in', 'to_coa_id', 'Goes into'], ['moneyOut', 'ph-arrow-up-right', 'Take money out', 'accounting.money.out', 'from_coa_id', 'Leaves'], ['moveBetween', 'ph-swap', 'Move between own accounts', 'accounting.money.between', null, '']] as [$id, $icon, $title, $route, $field, $label])
<x-modal :id="$id" size="lg" :icon="$icon" :title="$title"><form method="POST" action="{{ route($route) }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4">
    @foreach($field ? [[$field, $label]] : [['from_coa_id', 'From'], ['to_coa_id', 'To']] as [$name, $caption])<x-field :label="$caption" :name="$name" required><x-form.select :id="$id.$name" :name="$name" required><option value="">Choose</option>@foreach($open as $account)<option value="{{ $account->coa_id }}">{{ $account->name }} ({{ number_format($held[$account->coa_id] ?? 0) }})</option>@endforeach</x-form.select></x-field>@endforeach
    @if($field)<x-field :label="$id === 'moneyIn' ? 'Whose money it is' : 'Given to'" name="source" required><x-form.select :id="$id.'source'" name="source" required>@foreach(MoneyMove::SOURCES as $value => [$name]) @continue($id === 'moneyOut' && $value === 'opening')<option value="{{ $value }}">{{ $name }}</option>@endforeach</x-form.select></x-field>@endif
    <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" :id="$id.'amount'" name="amount" min="1" step="any" required /></x-field>
    @if($accounts->contains->isForeign())<x-field label="Amount in the other currency" name="fx_amount" hint="Only when one of the accounts is not in shillings" :error="$errors->first('fx_amount')"><x-form.input type="number" :id="$id.'fx'" name="fx_amount" min="0.01" step="any" /></x-field>@endif
    @unless($field)<x-field label="What the bank or network took (TZS)" name="fee"><x-form.input type="number" :id="$id.'fee'" name="fee" min="0" step="any" /></x-field>@endunless
    <x-field label="Date" name="moved_on" required><x-form.input type="date" :id="$id.'on'" name="moved_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
    <x-field label="Reference" name="reference" hint="On the bank slip or phone message"><x-form.input :id="$id.'ref'" name="reference" maxlength="100" /></x-field>
    <x-field label="Note" name="note"><x-form.input :id="$id.'note'" name="note" maxlength="255" /></x-field>
</div>@include('insurer._buttons', ['modal' => $id, 'label' => 'Save'])</form></x-modal>
@endforeach
<x-modal id="pettyCash" icon="ph-coins" title="Petty cash" subtitle="Small costs are paid from this box, and it is filled up to its limit"><form method="POST" action="" class="space-y-4">@csrf
    <x-field label="Who keeps it" name="keeper_id" :error="$errors->first('keeper_id')"><x-form.select id="keeper_id" name="keeper_id"><option value="">Choose</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="The most it may hold (TZS)" name="float_limit" hint="Leave empty when it is no longer petty cash"><x-form.input type="number" id="float_limit" name="float_limit" min="1" step="any" /></x-field>
    @include('insurer._buttons', ['modal' => 'pettyCash', 'label' => 'Save'])</form></x-modal>
<x-modal id="fillPetty" icon="ph-arrow-line-down" title="Fill up petty cash" subtitle="It is brought back to its limit"><form method="POST" action="" class="space-y-4">@csrf
    <p class="text-sm">What was spent and is put back: <strong data-amount></strong></p>
    <x-field label="From" name="from_coa_id" required><x-form.select id="fill_from" name="from_coa_id" required><option value="">Choose</option>@foreach($open->reject->isForeign() as $account)<option value="{{ $account->coa_id }}">{{ $account->name }} ({{ number_format($held[$account->coa_id] ?? 0) }})</option>@endforeach</x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Date" name="moved_on" required><x-form.input type="date" id="fill_on" name="moved_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field><x-field label="Reference" name="reference"><x-form.input id="fill_ref" name="reference" maxlength="100" /></x-field></div>
    @include('insurer._buttons', ['modal' => 'fillPetty', 'label' => 'Fill it up'])</form></x-modal>
@push('scripts')
<script>
    function pettyForm(id, url, amount, keeper) {
        const form = document.querySelector('#' + id + ' form');
        form.action = url;
        if (id === 'pettyCash') { form.float_limit.value = amount ?? ''; form.keeper_id.value = keeper ?? ''; }
        else { form.querySelector('[data-amount]').textContent = 'TZS ' + Number(amount).toLocaleString(); }
        openModal(id);
    }
</script>
@endpush
<x-modal id="undoMove" icon="ph-arrow-counter-clockwise" title="Reverse it" subtitle="A correcting journal is written today"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Reason" name="u_reason" required><x-form.input id="u_reason" name="reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'undoMove', 'label' => 'Reverse'])</form></x-modal>
@endsection
