@extends('layouts.auth')

@section('title', 'FedhaDesk - Enter your code')

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-semibold mb-1">Enter your code</h1>
    <p class="text-gray-500">Open the authenticator app on your phone and type the 6-digit code for FedhaDesk.</p>
</div>

<form method="POST" action="{{ route('login.code.post') }}" class="space-y-5">
    @csrf
    <div>
        <label for="code" class="block text-sm font-semibold text-gray-600 mb-1.5">Code</label>
        <input id="code" type="text" name="code" required autofocus autocomplete="one-time-code" maxlength="30"
               class="w-full px-4 py-2.5 border border-[#D0D5E3] rounded-lg text-lg tracking-widest text-gray-900 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8]">
        @error('code')<p class="text-red-600 text-sm mt-1" role="alert">{{ $message }}</p>@enderror
        <p class="text-sm text-gray-500 mt-2">Lost your phone? Type one of your recovery codes, or ask your director to turn this step off for you.</p>
    </div>

    <button type="submit" data-wait="Checking…" class="kade-btn kade-btn-primary w-full justify-center">Continue</button>
</form>

<p class="mt-8 text-center text-sm"><a href="{{ route('login') }}" class="text-[#2F5D5B] hover:text-[#244A48] font-medium">Back to sign in</a></p>
@endsection
