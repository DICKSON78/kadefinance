@extends('layouts.auth')

@section('title', 'FedhaDesk - Sign In')

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-semibold mb-1">Sign in</h1>
    <p class="text-gray-500">Use the email your institution registered for you.</p>
</div>

<!-- Display Errors -->
@if($errors->any())
<div id="login-alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
    <div class="flex items-center">
        <i class="ph ph-warning-circle mr-2 text-red-600"></i>
        <span class="text-red-600 text-sm font-medium">{{ $errors->first() }}</span>
        <button type="button" class="ml-auto text-red-400 hover:text-red-600" onclick="document.getElementById('login-alert').remove();" style="border:none;background:none;cursor:pointer;">
            <span>&times;</span>
        </button>
    </div>
</div>
@endif

@if(session('status'))
<div id="login-status" class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-lg mb-6 flex items-center">
    <span class="mark mark-success text-xl mr-2" aria-hidden="true"><i class="ph-fill ph-seal-check"></i></span>
    <span>{{ session('status') }}</span>
</div>
@endif

<!-- Login Form -->
<form method="POST" action="{{ route('login.post') }}" class="space-y-5">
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

    <div>
        <div class="flex items-center justify-between mb-1.5">
            <label for="password" class="block text-sm font-semibold text-gray-600">Password</label>
            <a href="{{ route('password.request') }}" class="text-sm text-[#2F5D5B] hover:text-[#244A48] font-medium">Forgot password?</a>
        </div>
        <div class="relative">
            <i class="ph ph-lock-simple absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="password" type="password" name="password" required
                   class="w-full pl-11 pr-11 py-2.5 border border-[#D0D5E3] rounded-lg text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8]"
                   placeholder="••••••••">
            <button type="button" onclick="togglePassword('password')" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-600 transition-colors" style="border:none;background:none;cursor:pointer;">
                <i class="ph ph-eye" id="password_icon"></i>
            </button>
        </div>
        @error('password')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
    </div>

    <div class="flex items-center">
        <label class="flex items-center cursor-pointer">
            <input type="checkbox" name="remember"
                   class="h-4 w-4 rounded border-gray-300 text-[#5F6299] focus:ring-[#6E72A8] bg-white">
            <span class="ml-2 block text-sm text-gray-500 font-medium">Remember me</span>
        </label>
    </div>

    <button type="submit" class="w-full py-2.5 text-white rounded-lg font-bold text-sm transition-colors"
            style="background:#2F5D5B;" onmouseover="this.style.background='#244A48'" onmouseout="this.style.background='#2F5D5B'">
        Sign in
    </button>
</form>

<button type="button" class="kade-btn kade-btn-outline w-full justify-center mt-3 max-md:hidden!" data-install hidden><i class="ph ph-download-simple"></i> Install the app on this computer</button>

<!-- Sign Up Link -->
<div class="mt-10 text-center">
    <p class="text-gray-500 text-sm">
        New to FedhaDesk?
        <a href="{{ route('register') }}" class="text-[#2F5D5B] hover:text-[#244A48] font-semibold transition-colors">Start your {{ config('saas.trial_days') }}-day free trial</a>
    </p>
    <p class="text-gray-400 text-xs mt-4">
        <a href="{{ route('terms') }}" class="text-gray-400 hover:text-[#2F5D5B] transition-colors">Terms of Service</a> ·
        <a href="{{ route('privacy') }}" class="text-gray-400 hover:text-[#2F5D5B] transition-colors">Privacy Policy</a>
    </p>
</div>

<script>
function togglePassword(id) {
    const input = document.getElementById(id);
    const icon = document.getElementById(id + '_icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('ph-eye');
        icon.classList.add('ph-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('ph-eye-slash');
        icon.classList.add('ph-eye');
    }
}
</script>
@endsection