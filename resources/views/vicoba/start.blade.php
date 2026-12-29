@extends('layouts.app')

@section('title', 'Starting balances - FedhaDesk')

@section('content')
<x-page-head title="Starting balances" :subtitle="$group->name.': for a group that already runs. A new group skips this page.'" :backUrl="route('vicoba.show', $group)" />
@if(! $isOpen)
    <section class="card"><x-empty icon="ph-check-circle" title="This group already has records here" subtitle="Starting balances are written only before the first meeting." /></section>
@elseif($members->isEmpty())
    <section class="card"><x-empty icon="ph-users-three" title="Add the members first"><x-slot:action><a href="{{ route('vicoba.members.add', $group) }}" class="kade-btn kade-btn-primary">Add members</a></x-slot:action></x-empty></section>
@else
@php $value = (float) $group->config['share_value']; @endphp
<form method="POST" action="{{ route('vicoba.start.store', $group) }}" class="space-y-4" x-data="{ value: {{ $value }}, social: @js(old('social', '')), profit: @js(old('profit', '')), rows: @js($members->mapWithKeys(fn ($member) => [$member->id => ['shares' => old('members.'.$member->id.'.shares', ''), 'loan' => old('members.'.$member->id.'.loan', '')]])), sum(key) { return Object.values(this.rows).reduce((total, row) => total + (Number(row[key]) || 0), 0); }, get box() { return this.sum('shares') * this.value + Number(this.profit || 0) - this.sum('loan') + Number(this.social || 0); } }">@csrf
    <section class="card p-5"><div class="grid sm:grid-cols-3 gap-4">
        <x-field label="On this day" name="day" required :error="$errors->first('day')"><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Social fund (TZS)" name="social"><input class="kade-input" type="number" min="0" name="social" id="social" x-model="social"></x-field>
        <x-field label="Profit so far (TZS)" name="profit" hint="Interest and fines received in this cycle"><input class="kade-input" type="number" min="0" name="profit" id="profit" x-model="profit"></x-field></div></section>
    <section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Member</th><th>Shares held</th><th>Own part of the social fund</th><th>Owes on a loan</th><th>Weeks left</th></tr></thead><tbody>
        @foreach($members as $member)<tr><td class="font-medium whitespace-nowrap">{{ $member->name }}</td><td><input class="kade-input !w-28" type="number" min="0" name="members[{{ $member->id }}][shares]" x-model="rows[{{ $member->id }}].shares" aria-label="Shares of {{ $member->name }}"></td><td><input class="kade-input !w-36" type="number" min="0" name="members[{{ $member->id }}][social]" value="{{ old('members.'.$member->id.'.social') }}" aria-label="Social fund of {{ $member->name }}"></td><td><input class="kade-input !w-36" type="number" min="0" name="members[{{ $member->id }}][loan]" x-model="rows[{{ $member->id }}].loan" aria-label="Loan of {{ $member->name }}"></td><td><input class="kade-input !w-24" type="number" min="1" name="members[{{ $member->id }}][weeks]" value="{{ old('members.'.$member->id.'.weeks') }}" aria-label="Weeks left for {{ $member->name }}"></td></tr>@endforeach
    </tbody></table></div>
    <div class="p-5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-4"><p class="text-sm">Money that should be in hand on that day: <b class="text-lg tabular-nums" :class="box < 0 && 'text-red-700'" x-text="'TZS ' + box.toLocaleString('en-US')"></b><span class="block text-gray-600">Count the box and the accounts. If it does not agree, look for the mistake before saving.</span></p><button type="submit" class="kade-btn kade-btn-primary">Save starting balances</button></div></section>
</form>
@endif
@endsection
