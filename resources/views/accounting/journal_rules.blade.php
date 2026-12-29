@extends('layouts.app')
@section('title', 'Journal rules - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Journal rules" subtitle="For journals you write often: only the amount is left to fill in"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRule')"><i class="ph ph-plus"></i> Add rule</button></x-slot:actions></x-page-head>
<div class="grid lg:grid-cols-2 gap-4">
    @forelse($rules as $rule)
        <section class="card p-5">
            <div class="flex items-start justify-between gap-3"><div><h2 class="font-semibold">{{ $rule->name }} @unless($rule->is_active)<span class="badge badge-gray">Off</span>@endunless</h2>@if($rule->description)<p class="text-sm text-gray-600">{{ $rule->description }}</p>@endif</div>
                <div class="flex gap-2 shrink-0"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('rule{{ $rule->id }}')">Edit</button><form method="POST" action="{{ route('accounting.rules.destroy', $rule) }}" data-confirm="Remove this rule?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form></div></div>
            <dl class="grid grid-cols-2 gap-3 text-sm my-4">@foreach(['debit_accounts' => 'Debit', 'credit_accounts' => 'Credit'] as $field => $label)<div><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium">{{ collect($rule->$field)->map(fn ($id) => $accounts[$id]->name ?? 'Closed account')->implode(', ') }}</dd></div>@endforeach</dl>
            @if($rule->is_active)<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('write{{ $rule->id }}')"><i class="ph ph-pencil-line"></i> Write journal</button>@endif
        </section>
    @empty<section class="card lg:col-span-2"><x-empty icon="ph-list-checks" title="No rules" subtitle="Add one for rent, bank charges, or anything you book every month." /></section>@endforelse
</div>
<x-modal id="newRule" icon="ph-list-checks" title="Add rule" size="lg"><form method="POST" action="{{ route('accounting.rules.store') }}" class="space-y-4">@csrf @include('accounting._rule_fields', ['rule' => null]) @include('insurer._buttons', ['modal' => 'newRule', 'label' => 'Save'])</form></x-modal>
@foreach($rules as $rule)
<x-modal id="rule{{ $rule->id }}" icon="ph-list-checks" title="{{ $rule->name }}" size="lg"><form method="POST" action="{{ route('accounting.rules.update', $rule) }}" class="space-y-4">@csrf @method('PUT') @include('accounting._rule_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active)> In use</label>@include('insurer._buttons', ['modal' => 'rule'.$rule->id, 'label' => 'Save'])</form></x-modal>
<x-modal id="write{{ $rule->id }}" icon="ph-pencil-line" title="{{ $rule->name }}" subtitle="Saved as a draft"><form method="POST" action="{{ route('accounting.rules.write', $rule) }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Date" :name="'date_'.$rule->id" required><x-form.input type="date" :id="'date_'.$rule->id" name="entry_date" value="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Amount (TZS)" :name="'amount_'.$rule->id" required><x-form.input type="number" :id="'amount_'.$rule->id" name="amount" min="0.01" step="any" required /></x-field>
        @foreach(['debit_id' => ['Debit', $rule->debit_accounts], 'credit_id' => ['Credit', $rule->credit_accounts]] as $field => [$label, $ids])<x-field :label="$label" :name="$field.$rule->id" required><x-form.select :id="$field.$rule->id" name="{{ $field }}">@foreach($ids as $id)@isset($accounts[$id])<option value="{{ $id }}">{{ $accounts[$id]->code }} {{ $accounts[$id]->name }}</option>@endisset @endforeach</x-form.select></x-field>@endforeach
        <x-field label="Branch" :name="'branch_'.$rule->id"><x-form.select :id="'branch_'.$rule->id" name="branch_id"><option value="">All together</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="What for" :name="'note_'.$rule->id"><x-form.input :id="'note_'.$rule->id" name="note" maxlength="255" placeholder="{{ $rule->name }}" /></x-field>
    </div>@include('insurer._buttons', ['modal' => 'write'.$rule->id, 'label' => 'Write'])</form></x-modal>
@endforeach
@endsection
