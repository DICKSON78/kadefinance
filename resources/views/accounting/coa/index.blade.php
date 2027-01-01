@extends('layouts.app')

@section('title', 'Chart of Accounts - FedhaDesk')

@section('content')
@php
    $icons = ['Asset' => 'ph-buildings', 'Liability' => 'ph-receipt', 'Equity' => 'ph-scales', 'Income' => 'ph-trend-up', 'Expense' => 'ph-trend-down'];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Chart of Accounts" subtitle="The accounts money is posted to, with their balances today">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addAccount')"><i class="ph ph-plus"></i> Add account</button></x-slot:actions>
</x-page-head>

<div x-data="{
        tab: @js(array_keys($types)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'Asset',
        search: '',
        edit: {},
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
        open(account) { this.edit = account; openModal('editAccount'); },
    }">
    <div class="flex flex-wrap items-center gap-2 mb-4">
        @foreach($types as $type => $label)
            <button type="button" class="kade-chip !px-4 !py-2 !text-sm" :class="tab === '{{ $type }}' && ! search && 'active'" @click="show('{{ $type }}'); search = ''"><i class="ph {{ $icons[$type] }}"></i> {{ $label }} ({{ $accounts->get($type, collect())->count() }})</button>
        @endforeach
        <div class="w-full sm:w-64 sm:ml-auto"><x-form.input type="search" x-model="search" placeholder="Search all accounts" aria-label="Search all accounts" /></div>
    </div>

    <section class="card">
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table data-plain class="kade-table">
                <thead><tr><th>Code</th><th>Account</th><th>Type</th><th>Grows with</th><th class="text-right">Entries</th><th class="text-right">Balance</th><th></th></tr></thead>
                @foreach($types as $type => $label)
                    <tbody x-show="search || tab === '{{ $type }}'" @if(! $loop->first) x-cloak @endif>
                        @foreach($accounts->get($type, []) as $account)
                            <tr x-show="! search || @js(Str::lower($account->code.' '.$account->name)).includes(search.toLowerCase())">
                                <td>{{ $account->code }}</td>
                                <td><a href="{{ route('accounting.ledger', ['coa_id' => $account->id]) }}" class="font-medium text-[#4E5186] hover:underline">{{ $account->name }}</a>
                                    @if($account->is_kept)<i class="ph ph-lock-simple text-gray-500 ml-1" title="Follows its own records. No journals by hand."></i>@endif
                                    @unless($account->is_active)<span class="badge badge-gray ml-1">Not in use</span>@endunless</td>
                                <td class="text-gray-600">{{ $label }}</td>
                                <td class="text-gray-600">{{ $account->normal_balance }}</td>
                                <td class="text-right tabular-nums">{{ number_format($account->journal_lines_count) }}</td>
                                <td class="text-right tabular-nums font-semibold">{{ number_format($account->balance, 2) }}</td>
                                <td>
                                    <div class="flex justify-end gap-1.5">
                                        <button type="button" class="kade-icon-btn kade-icon-btn-brand" title="Edit" aria-label="Edit {{ $account->name }}"
                                                @click="open(@js(['url' => route('accounting.coa.update', $account), 'code' => $account->code, 'name' => $account->name, 'description' => $account->description, 'type' => $account->type, 'section' => $account->section ?? '', 'active' => $account->is_active ? '1' : '0', 'hand' => $account->is_kept ? '0' : '1']))"><i class="ph ph-pencil-simple"></i></button>
                                        @if($account->journal_lines_count === 0)
                                            <form method="POST" action="{{ route('accounting.coa.destroy', $account) }}">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete" aria-label="Delete {{ $account->name }}" data-confirm="Delete account {{ $account->code }} {{ $account->name }}?"><i class="ph ph-trash"></i></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    </section>

    <x-modal id="editAccount" icon="ph-pencil-simple" title="Edit account" subtitle="The code and type stay, because posted journals depend on them">
        <form method="POST" :action="edit.url" class="space-y-4">
            @csrf @method('PUT')
            <p class="text-sm text-gray-600">Account <strong x-text="edit.code"></strong></p>
            <div><label class="form-label" for="edit_name">Name <span class="req">*</span></label><x-form.input id="edit_name" name="name" x-model="edit.name" required /></div>
            <div><label class="form-label" for="edit_description">Description</label><x-form.textarea id="edit_description" name="description" rows="2" x-model="edit.description"></x-form.textarea></div>
            <div x-show="['Income', 'Expense'].includes(edit.type)"><label class="form-label" for="edit_section">Place in the profit and loss</label><x-form.select id="edit_section" name="section" x-model="edit.section"><option value="">Let the system decide</option>@foreach($sections as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="edit_active">In use?</label><x-form.select id="edit_active" name="is_active" x-model="edit.active"><option value="1">Yes</option><option value="0">No, hide it from new entries</option></x-form.select></div>
            <div><label class="form-label" for="edit_hand">Journals by hand</label><x-form.select id="edit_hand" name="by_hand" x-model="edit.hand"><option value="1">Allowed</option><option value="0">Not allowed, it follows its own records</option></x-form.select>
                <p class="text-sm text-gray-600 mt-1">Accounts of loans, savings, bills and salaries move with the work itself. An entry by hand there would make the books say something else than the records.</p></div>
            <div class="flex justify-end gap-3 pt-2"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('editAccount')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
        </form>
    </x-modal>
</div>

<x-modal id="addAccount" icon="ph-plus" title="Add account">
    <form method="POST" action="{{ route('accounting.coa.store') }}" class="space-y-4" x-data="{ type: @js(old('type', 'Expense')) }">
        @csrf
        <div class="grid sm:grid-cols-3 gap-4">
            <div><label class="form-label" for="code">Code <span class="req">*</span></label><x-form.input id="code" name="code" value="{{ old('code') }}" required maxlength="20" placeholder="6810" /></div>
            <div class="sm:col-span-2"><label class="form-label" for="name">Name <span class="req">*</span></label><x-form.input id="name" name="name" value="{{ old('name') }}" required placeholder="Fuel" /></div>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label" for="type">Type <span class="req">*</span></label>
                <x-form.select id="type" name="type" x-model="type" required>@foreach($types as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="normal_balance">Grows with <span class="req">*</span></label>
                <x-form.select id="normal_balance" name="normal_balance" x-bind:value="['Asset', 'Expense'].includes(type) ? 'Debit' : 'Credit'" required><option value="Debit">Debit</option><option value="Credit">Credit</option></x-form.select></div>
        </div>
        <div x-show="['Income', 'Expense'].includes(type)"><label class="form-label" for="section">Place in the profit and loss</label><x-form.select id="section" name="section" ><option value="">Let the system decide</option>@foreach($sections as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-form.select></div>
        <div><label class="form-label" for="description">Description</label><x-form.textarea id="description" name="description" rows="2">{{ old('description') }}</x-form.textarea></div>
        <div class="flex justify-end gap-3 pt-2"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addAccount')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Add account</button></div>
    </form>
</x-modal>
@if($errors->hasAny(['code', 'name', 'type', 'normal_balance']) && old('code'))
    @push('scripts')<script>openModal('addAccount')</script>@endpush
@endif
@endsection
