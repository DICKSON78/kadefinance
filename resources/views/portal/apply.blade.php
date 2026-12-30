@extends('portal.layout')
@section('title', __('Ask for a loan'))
@section('content')
@if(session('sent'))
    <section class="card p-6 text-center"><span class="mark mark-success text-6xl" aria-hidden="true"><i class="ph-fill ph-seal-check"></i></span><h1 class="text-xl font-semibold mt-3">{{ __('We have received it. We will call you.') }}</h1><p class="mt-2 text-gray-600">{{ __('Keep your phone on, and have your ID ready.') }}</p></section>
@else
    <h1 class="text-2xl font-semibold mb-1">{{ __('Ask for a loan') }}</h1><p class="text-gray-600 mb-5">{{ __('Write a few details and we will call you. It costs nothing.') }}</p>
    <section class="card p-5"><form method="POST" action="{{ route('apply.send', ['code' => $institution->code, 'by' => request('by')]) }}" class="space-y-4">@csrf
        <div class="hidden" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field :label="__('First name')" name="first_name" required><x-form.input id="first_name" name="first_name" maxlength="100" autocomplete="given-name" :value="old('first_name')" required /></x-field>
            <x-field :label="__('Last name')" name="last_name" required><x-form.input id="last_name" name="last_name" maxlength="100" autocomplete="family-name" :value="old('last_name')" required /></x-field>
            <x-field :label="__('Phone')" name="phone" required><x-form.input type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel" placeholder="0712 345 678" :value="old('phone')" required /></x-field>
            @if($branches->count() > 1)<x-field :label="__('Nearest office')" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">{{ __('Choose') }}</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>@endif
        </div>
        @include('portal._loan_fields', ['must' => false])
        <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="agreed" value="1" class="mt-1" @checked(old('agreed')) required><span>{{ __(':name may keep these details and call me about a loan.', ['name' => $institution->name]) }}</span></label>
        <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Send') }}</button>
    </form></section>
    @if($portalOn)<p class="text-sm mt-4">{{ __('Already a client?') }} <a class="font-medium underline" href="{{ route('portal.sign_in', $institution->code) }}">{{ __('See your loans and savings') }}</a></p>@endif
@endif
@endsection
