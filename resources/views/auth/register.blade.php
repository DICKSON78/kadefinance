@extends('layouts.auth')

@section('title', 'Start your free trial - FedhaDesk')
@section('auth-width', 'max-w-2xl')

@section('content')
@include('auth._registration')
<p class="text-center text-sm text-gray-600 mt-7">{{ config('saas.trial_days') }} days free, no card needed. Already registered? <a href="{{ route('login') }}" class="text-[#2F5D5B] font-semibold">Sign in</a></p>
@endsection
