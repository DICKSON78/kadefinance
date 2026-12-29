@extends('portal.layout')
@section('title', __('Ask for a loan'))
@section('content')
<h1 class="text-2xl font-semibold mb-1">{{ __('Ask for a loan') }}</h1><p class="text-gray-600 mb-5">{{ __('We will look at it and call you.') }}</p>
<section class="card p-5"><form method="POST" action="{{ route('portal.ask.send', $institution->code) }}" class="space-y-4">@csrf @include('portal._loan_fields', ['must' => true])<button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3">{{ __('Send') }}</button></form></section>
@endsection
