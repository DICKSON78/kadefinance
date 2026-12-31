@extends('layouts.app')
@section('title', 'Decision rules - FedhaDesk')
@section('content')
@php
    $tones = ['refuse' => 'red', 'refer' => 'amber', 'note' => 'blue', 'points' => 'gray'];
    $fields = \App\Services\DecisionRules::FIELDS; $figure = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
@endphp
<x-page-head title="Decision rules" subtitle="What is looked at before a loan is approved, and again when it is paid out"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRule')"><i class="ph ph-plus"></i> New rule</button></x-slot:actions></x-page-head>
<section class="card mb-4"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Rule</th><th>When</th><th>Then</th><th>For</th><th></th></tr></thead><tbody>
    @forelse($rules as $rule)<tr class="{{ $rule->is_active ? '' : 'opacity-60' }}"><td class="font-medium">{{ $rule->name }}</td><td>{{ $fields[$rule->field] }} {{ \App\Models\DecisionRule::TESTS[$rule->test] }} {{ $rule->test === 'unknown' ? '' : $figure($rule->value) }}</td><td><span class="badge badge-{{ $rule->is_active ? $tones[$rule->outcome] : 'gray' }}">{{ $rule->is_active ? ['refuse' => 'Refuse', 'refer' => 'Director', 'note' => 'Warning', 'points' => ($rule->points > 0 ? '+' : '').$rule->points.' points'][$rule->outcome] : 'Off' }}</span></td><td>{{ $rule->product?->name ?? 'Every product' }}</td>
        <td><div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('rule{{ $rule->id }}')">Edit</button><form method="POST" action="{{ route('loans.decisions.destroy', $rule) }}" data-confirm="Remove this rule?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn" aria-label="Remove"><i class="ph ph-trash"></i></button></form></div></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-scales" title="No rules of your own" subtitle="Limits, collateral and guarantors are checked anyway. Add what else matters to you, such as age or debts elsewhere." /></td></tr>@endforelse
</tbody></table></div></section>
<form method="POST" action="{{ route('loans.decisions.settings') }}" class="grid lg:grid-cols-2 gap-4 mb-4">@csrf
    <x-section icon="ph-gauge" title="The score" subtitle="How many points each part can give. 0 leaves it out. What is not known is left out by itself.">
        <div class="grid sm:grid-cols-2 gap-4">@foreach(\App\Services\CreditScoringService::PARTS as $key => $label)<x-field :label="$label" :name="'weight_'.$key"><x-form.input type="number" :id="'weight_'.$key" name="weights[{{ $key }}]" min="0" max="100" :value="old('weights.'.$key, $settings['weights'][$key])" required /></x-field>@endforeach</div>
    </x-section>
    <x-section icon="ph-identification-card" title="Checking who clients are">
        <label class="flex items-start gap-3 text-sm mb-4"><input type="checkbox" name="needs_check" value="1" class="mt-0.5" @checked(old('needs_check', $settings['needs_check']))><span>A loan needs a client whose identity was checked<span class="block text-gray-600">Without it only a director approves, with a reason.</span></span></label>
        <div class="grid sm:grid-cols-3 gap-4">@foreach(\App\Models\ClientCheck::RISKS as $key => $label)<x-field :label="$label.' risk, again after (days)'" :name="'days_'.$key"><x-form.input type="number" :id="'days_'.$key" name="check_days[{{ $key }}]" min="1" max="3650" :value="old('check_days.'.$key, $settings['check_days'][$key])" required /></x-field>@endforeach</div>
        <button type="submit" class="kade-btn kade-btn-primary mt-5">Save</button>
    </x-section>
</form>
<div class="mb-4"><x-section icon="ph-identification-card" title="Looking up identity numbers" subtitle="Whose NIDA number it is, asked from the page of the client. Without a connection somebody looks at the card.">
    <form method="POST" action="{{ route('loans.decisions.register') }}" class="space-y-5" x-data="{ way: @js(old('way', $register['way'])) }">@csrf
        <div class="grid sm:grid-cols-3 gap-3">@foreach(\App\Services\IdentityRegister::WAYS as $value => $label)<label class="reg-option"><input type="radio" name="way" value="{{ $value }}" x-model="way"> <span>{{ $label }}</span></label>@endforeach</div>
        <div x-show="way !== 'off'" class="space-y-5">
            <p class="text-sm text-gray-600" x-show="way === 'prembly'">Open an account with Prembly and copy its key here. They look the number up and charge for each question.</p>
            <p class="text-sm text-gray-600" x-show="way === 'own'">NIDA gives the address, the key and the names of the fields after you sign with them.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div x-show="way === 'own'"><x-field label="Address" name="reg_url" hint="Starts with https"><x-form.input type="url" id="reg_url" name="url" maxlength="500" :value="old('url', $register['url'])" ::required="way === 'own'" ::disabled="way !== 'own'" /></x-field></div>
                <div x-show="way === 'own'"><x-field label="Header that carries the key" name="reg_header"><x-form.input id="reg_header" name="header" maxlength="60" :value="old('header', $register['header'])" ::disabled="way !== 'own'" /></x-field></div>
                <x-field label="Key" name="reg_token" :hint="$register['has_token'] ? 'Kept. Write a new one to change it.' : null"><x-form.input type="password" id="reg_token" name="token" maxlength="2000" autocomplete="new-password" /></x-field>
            </div>
            <fieldset x-show="way === 'own'" :disabled="way !== 'own'"><legend class="form-label">Names NIDA uses for what we send. Empty is not sent.</legend><div class="grid sm:grid-cols-4 gap-4">@foreach(\App\Services\IdentityRegister::ASKED as $key => $label)<x-field :label="$label" :name="'reg_ask_'.$key"><x-form.input :id="'reg_ask_'.$key" name="ask[{{ $key }}]" maxlength="100" :value="old('ask.'.$key, $register['ask'][$key] ?? '')" /></x-field>@endforeach</div></fieldset>
            <fieldset><legend class="form-label">Where the answer holds each part, for example data.first_name. Empty tries the usual names.</legend><div class="grid sm:grid-cols-3 gap-4">@foreach(\App\Services\IdentityRegister::ANSWER as $key => [$label])<x-field :label="$label" :name="'reg_answer_'.$key"><x-form.input :id="'reg_answer_'.$key" name="answer[{{ $key }}]" maxlength="100" :value="old('answer.'.$key, $register['answer'][$key] ?? '')" /></x-field>@endforeach</div></fieldset>
            <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="needed" value="1" class="mt-0.5" @checked(old('needed', $register['needed']))><span>A client passes the identity check only after the register agrees</span></label>
        </div>
        <button type="submit" class="kade-btn kade-btn-primary">Save</button>
    </form>
</x-section></div>
<x-section icon="ph-plugs-connected" title="Credit bureau" subtitle="The bureau gives its members an address, a key and the names of its fields. Without a connection, reports are written by hand on the client page.">
    <form method="POST" action="{{ route('loans.decisions.bureau') }}" class="space-y-5">@csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Name of the bureau" name="bureau_name"><x-form.input id="bureau_name" name="name" maxlength="255" :value="old('name', $bureau['name'])" /></x-field>
            <x-field label="Address" name="url" hint="Starts with https"><x-form.input type="url" id="url" name="url" maxlength="500" :value="old('url', $bureau['url'])" /></x-field>
            <x-field label="Header that carries the key" name="header"><x-form.input id="header" name="header" maxlength="60" :value="old('header', $bureau['header'])" /></x-field>
            <x-field label="Key" name="token" :hint="$bureau['has_token'] ? 'Kept. Write a new one to change it.' : 'Exactly as the bureau wants it, with the word Bearer if it asks for that'"><x-form.input type="password" id="token" name="token" maxlength="2000" autocomplete="new-password" /></x-field>
        </div>
        <fieldset><legend class="form-label">Names the bureau uses for what we send. Empty is not sent.</legend><div class="grid sm:grid-cols-3 gap-4">@foreach(\App\Services\CreditBureau::ASKED as $key => $label)<x-field :label="$label" :name="'ask_'.$key"><x-form.input :id="'ask_'.$key" name="ask[{{ $key }}]" maxlength="100" :value="old('ask.'.$key, $bureau['ask'][$key] ?? '')" /></x-field>@endforeach</div></fieldset>
        <fieldset><legend class="form-label">Where the answer holds each figure, for example data.score</legend><div class="grid sm:grid-cols-3 gap-4">@foreach(['reference' => 'Report number'] + \App\Models\BureauReport::FIGURES as $key => $label)<x-field :label="$label" :name="'answer_'.$key"><x-form.input :id="'answer_'.$key" name="answer[{{ $key }}]" maxlength="100" :value="old('answer.'.$key, $bureau['answer'][$key] ?? '')" /></x-field>@endforeach</div></fieldset>
        <button type="submit" class="kade-btn kade-btn-primary">Save</button>
    </form>
</x-section>
<x-modal id="newRule" icon="ph-scales" title="New rule" size="lg"><form method="POST" action="{{ route('loans.decisions.store') }}" class="space-y-4">@csrf @include('loans._rule_fields', ['rule' => null]) @include('insurer._buttons', ['modal' => 'newRule', 'label' => 'Save'])</form></x-modal>
@foreach($rules as $rule)<x-modal id="rule{{ $rule->id }}" icon="ph-scales" title="Edit rule" size="lg"><form method="POST" action="{{ route('loans.decisions.update', $rule) }}" class="space-y-4">@csrf @method('PUT') @include('loans._rule_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active)> In use</label>@include('insurer._buttons', ['modal' => 'rule'.$rule->id, 'label' => 'Save'])</form></x-modal>@endforeach
@endsection
