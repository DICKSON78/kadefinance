@extends('layouts.auth')

@section('title', 'FedhaDesk - Forgot Password')

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-semibold mb-1">Forgot Password?</h1>
    <p class="text-gray-500">Enter your email and we'll send you a secure reset link</p>
</div>

@if(session('status'))
<div id="forgot-status" class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-lg mb-6 flex items-center">
    <span class="mark mark-success text-xl mr-2" aria-hidden="true"><i class="ph-fill ph-seal-check"></i></span>
    <span>{{ session('status') }}</span>
</div>
@endif

@if($errors->any())
<div id="forgot-alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
    <ul class="list-disc list-inside ml-4 text-sm text-red-600">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('password.email') }}" class="space-y-5">
    @csrf
    <div>
        <label for="email" class="block text-sm font-semibold text-gray-600 mb-1.5">Email Address</label>
        <div class="relative">
            <i class="ph ph-envelope-simple absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full pl-11 pr-4 py-2.5 border border-[#D0D5E3] rounded-lg text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8]"
                   placeholder="you@institution.co.tz">
        </div>
    </div>

    <button type="submit" class="w-full py-2.5 text-white rounded-lg font-bold text-sm transition-colors"
            style="background:#2F5D5B;" onmouseover="this.style.background='#244A48'" onmouseout="this.style.background='#2F5D5B'">
        <i class="ph ph-paper-plane-tilt mr-2"></i> Send Reset Link
    </button>
</form>

<div class="mt-10 text-center">
    <p class="text-gray-500 text-sm">
        Remembered it?
        <a href="{{ route('login') }}" class="text-[#2F5D5B] hover:text-[#244A48] font-semibold transition-colors">Sign in</a>
    </p>
</div>
@endsection