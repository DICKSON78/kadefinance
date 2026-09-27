@extends('layouts.auth')

@section('title', 'KADEFinance - Sign In')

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
    <h1 class="text-4xl font-black text-gray-600 mb-3">Welcome Back</h1>
    <p class="text-gray-500 text-lg">Sign in to manage your institution's members, loans &amp; savings</p>
</div>

<!-- Display Errors -->
@if($errors->any())
<div id="login-alert" class="bg-red-50 border border-red-200 rounded-2xl p-4 mb-6">
    <div class="flex items-center">
        <i class="fas fa-exclamation-circle mr-2 text-red-600"></i>
        <span class="text-red-600 text-sm font-medium">Invalid email or password</span>
        <button type="button" class="ml-auto text-red-400 hover:text-red-600" onclick="document.getElementById('login-alert').remove();" style="border:none;background:none;cursor:pointer;">
            <span>&times;</span>
        </button>
    </div>
</div>
@endif

@if(session('status'))
<div id="login-status" class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-2xl mb-6 flex items-center">
    <i class="fas fa-check-circle mr-2"></i>
    <span>{{ session('status') }}</span>
</div>
@endif

<!-- Login Form -->
<form method="POST" action="{{ route('login.post') }}" class="space-y-5">
    @csrf
    <div>
        <label for="email" class="block text-sm font-semibold text-gray-600 mb-1.5">Email Address</label>
        <div class="relative">
            <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                   placeholder="you@institution.co.tz">
        </div>
        @error('email')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
    </div>

    <div>
        <div class="flex items-center justify-between mb-1.5">
            <label for="password" class="block text-sm font-semibold text-gray-600">Password</label>
            <a href="{{ route('password.request') }}" class="text-sm text-[#800020] hover:text-[#630018] font-medium">Forgot password?</a>
        </div>
        <div class="relative">
            <i class="fas fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="password" type="password" name="password" required
                   class="w-full pl-11 pr-11 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                   placeholder="••••••••">
            <button type="button" onclick="togglePassword('password')" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-600 transition-colors" style="border:none;background:none;cursor:pointer;">
                <i class="fas fa-eye" id="password_icon"></i>
            </button>
        </div>
        @error('password')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
    </div>

    <div class="flex items-center">
        <label class="flex items-center cursor-pointer">
            <input type="checkbox" name="remember"
                   class="h-4 w-4 rounded border-gray-300 text-[#800020] focus:ring-[#800020] bg-white">
            <span class="ml-2 block text-sm text-gray-500 font-medium">Remember me</span>
        </label>
    </div>

    <button type="submit" class="w-full py-3 text-white rounded-xl font-bold text-sm transition-all duration-200 shadow-md hover:shadow-lg"
            style="background:#800020;" onmouseover="this.style.background='#630018'" onmouseout="this.style.background='#800020'">
        <i class="fas fa-sign-in-alt mr-2"></i> SIGN IN
    </button>
</form>

<!-- Sign Up Link -->
<div class="mt-10 text-center">
    <p class="text-gray-500 text-sm">
        New to KADEFinance?
        <a href="{{ route('register') }}" class="text-[#800020] hover:text-[#630018] font-semibold transition-colors">Start your 5-day free trial</a>
    </p>
    <p class="text-gray-400 text-xs mt-4">
        <a href="{{ route('terms') }}" class="text-gray-400 hover:text-[#800020] transition-colors">Terms of Service</a> ·
        <a href="{{ route('privacy') }}" class="text-gray-400 hover:text-[#800020] transition-colors">Privacy Policy</a>
    </p>
</div>

<script>
function togglePassword(id) {
    const input = document.getElementById(id);
    const icon = document.getElementById(id + '_icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>
@endsection