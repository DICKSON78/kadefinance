@extends('layouts.auth')

@section('title', 'KADEFinance - Forgot Password')

@section('content')
<!-- Logo -->
<div class="text-center mb-10">
    <div class="flex items-center justify-center mb-3">
        <div class="w-12 h-12 rounded-full border-2 border-[#e8b44c] bg-white overflow-hidden flex items-center justify-center" style="box-shadow:0 4px 12px rgba(232,180,76,.5), 0 2px 6px rgba(0,0,0,.15);">
            <img src="/images/icon_gold.svg" alt="KADEFinance" class="w-6 h-6">
        </div>
    </div>
    <h2 class="text-lg font-black mb-[5px] leading-tight" style="letter-spacing:-.5px;text-shadow:0 1px 2px rgba(128,0,32,.18);">
        <span class="text-[#d99a2b]">KADE</span><span class="text-[#800020]">Finance</span>
    </h2>
    <h1 class="text-4xl font-black text-gray-600 mb-3">Forgot Password?</h1>
    <p class="text-gray-500 text-lg">Enter your email and we'll send you a secure reset link</p>
</div>

@if(session('status'))
<div id="forgot-status" class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-2xl mb-6 flex items-center">
    <i class="fas fa-check-circle mr-2"></i>
    <span>{{ session('status') }}</span>
</div>
@endif

@if($errors->any())
<div id="forgot-alert" class="bg-red-50 border border-red-200 rounded-2xl p-4 mb-6">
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
            <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                   placeholder="you@institution.co.tz">
        </div>
    </div>

    <button type="submit" class="w-full py-3 text-white rounded-xl font-bold text-sm transition-all duration-200 shadow-md hover:shadow-lg"
            style="background:#800020;" onmouseover="this.style.background='#630018'" onmouseout="this.style.background='#800020'">
        <i class="fas fa-paper-plane mr-2"></i> Send Reset Link
    </button>
</form>

<div class="mt-10 text-center">
    <p class="text-gray-500 text-sm">
        Remembered it?
        <a href="{{ route('login') }}" class="text-[#800020] hover:text-[#630018] font-semibold transition-colors">Sign in</a>
    </p>
</div>
@endsection