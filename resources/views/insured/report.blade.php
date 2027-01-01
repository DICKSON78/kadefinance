@extends('portal.layout')
@section('title', __('Report a loss'))
@section('content')
<h1 class="text-2xl font-semibold mb-1">{{ __('Report a loss') }}</h1><p class="text-gray-600 mb-5">{{ __('Tell us as soon as you can. Keep photos and the police report if there is one.') }}</p>
@if($policies->isEmpty())<div class="card p-4 text-sm text-gray-600">{{ __('You have no policy to report on. Call us.') }}</div>
@else
<form method="POST" action="{{ route('insured.report.send', $institution->code) }}" class="card p-5 space-y-4" x-data="{ policy: @js((string) old('policy_id', $policies->contains('id', $chosen) ? $chosen : ($policies->count() === 1 ? $policies[0]->id : ''))), items: @js($policies->mapWithKeys(fn ($policy) => [$policy->id => $policy->items->map(fn ($item) => ['id' => $item->id, 'name' => trim($item->description.' '.$item->identifier)])->values()])) }">@csrf
    <x-field :label="__('Policy')" name="policy_id" required><x-form.select id="policy_id" name="policy_id" x-model="policy" required><option value="">{{ __('Choose') }}</option>@foreach($policies as $policy)<option value="{{ $policy->id }}">{{ $policy->product->name }}, {{ $policy->policy_no }}</option>@endforeach</x-form.select></x-field>
    <div x-show="(items[policy] ?? []).length > 1" x-cloak><x-field :label="__('What was lost or damaged')" name="item_id"><x-form.select id="item_id" name="item_id"><option value="">{{ __('Everything') }}</option><template x-for="item in items[policy] ?? []" :key="item.id"><option :value="item.id" x-text="item.name"></option></template></x-form.select></x-field></div>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field :label="__('Day of the loss')" name="loss_on" required><x-form.input type="date" id="loss_on" name="loss_on" max="{{ today()->toDateString() }}" :value="old('loss_on')" required /></x-field>
        <x-field :label="__('What caused it')" name="cause" required><x-form.input id="cause" name="cause" maxlength="255" :placeholder="__('Accident, fire, theft, illness')" :value="old('cause')" required /></x-field>
        <x-field :label="__('Where it happened')" name="place"><x-form.input id="place" name="place" maxlength="255" :value="old('place')" /></x-field>
        <x-field :label="__('About how much was lost (TZS)')" name="estimate" required><x-form.input type="number" id="estimate" name="estimate" min="1" step="1" inputmode="numeric" :value="old('estimate')" required /></x-field>
    </div>
    <x-field :label="__('What happened')" name="description" required><x-form.textarea id="description" name="description" rows="5" maxlength="3000" required>{{ old('description') }}</x-form.textarea></x-field>
    <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Send') }}</button>
</form>
@endif
@endsection
