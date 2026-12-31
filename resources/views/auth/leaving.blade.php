@extends('layouts.auth')

@section('title', 'FedhaDesk - Going to '.$name)

@section('content')
<meta http-equiv="refresh" content="0;url={{ $address }}">
<h1 class="text-2xl font-semibold mb-1">Going to {{ $name }}</h1>
<p class="text-gray-500 mb-6">Choose the account you use for work. You come back here afterwards.</p>
<a href="{{ $address }}" class="kade-btn kade-btn-primary w-full justify-center">Continue to {{ $name }}</a>
<p class="mt-8 text-center text-sm"><a href="{{ route('users.profile') }}" class="text-[#2F5D5B] hover:text-[#244A48] font-medium">Back to my profile</a></p>
@endsection
