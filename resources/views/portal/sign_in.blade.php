@extends('portal.layout')
@section('title', __('Sign in'))
@section('content')
<section class="card p-6 max-w-md mx-auto mt-4">
    @if($choose->isNotEmpty())
        <h1 class="text-xl font-semibold mb-4">{{ __('Who are you?') }}</h1>
        @foreach($choose as $person)<form method="POST" action="{{ route($pages.'.enter', $institution->code) }}" class="mb-2">@csrf<input type="hidden" name="client" value="{{ $person->id }}"><button type="submit" class="kade-btn kade-btn-outline w-full justify-center py-3">{{ \App\Support\Person::name($person) }}</button></form>@endforeach
    @elseif($waiting)
        <h1 class="text-xl font-semibold mb-1">{{ __('Write the code') }}</h1><p class="text-gray-600 mb-4">{{ __('We sent six figures to your phone.') }}</p>
        <form method="POST" action="{{ route($pages.'.enter', $institution->code) }}" class="space-y-4">@csrf
            <x-field :label="__('Code')" name="code" required><x-form.input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus /></x-field>
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Sign in') }}</button></form>
        <p class="text-sm mt-4"><a class="underline" href="{{ route($pages.'.sign_in', [$institution->code, 'again' => 1]) }}">{{ __('Send another code') }}</a></p>
    @else
        <h1 class="text-xl font-semibold mb-1">{{ $pages === 'insured' ? __('See your policies and claims') : __('See your loans and savings') }}</h1><p class="text-gray-600 mb-4">{{ __('Use the phone you gave us when you registered.') }}</p>
        <form method="POST" action="{{ route($pages.'.code', $institution->code) }}" class="space-y-4">@csrf
            <x-field :label="__('Phone')" name="phone" required><x-form.input type="tel" id="phone" name="phone" maxlength="20" autocomplete="tel" placeholder="0712 345 678" :value="old('phone')" required /></x-field>
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Send me a code') }}</button></form>
    @endif
</section>
@endsection
