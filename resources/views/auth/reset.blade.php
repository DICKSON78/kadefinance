@extends('layouts.auth')

@section('title', 'KADEFinance - Reset Password')

@section('content')
<div class="mb-8">
    <h1 class="text-2xl font-semibold mb-1">Choose a New Password</h1>
    <p class="text-gray-500">Your new password must be strong and unique</p>
</div>

@if($errors->any())
<div id="reset-alert" class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
    <ul class="list-disc list-inside ml-4 text-sm text-red-600">
        @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('password.store') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <input type="hidden" name="email" value="{{ $email }}">

    <div>
        <label for="email" class="block text-sm font-semibold text-gray-600 mb-1.5">Email Address</label>
        <div class="relative">
            <i class="ph ph-envelope-simple absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required readonly
                   class="w-full pl-11 pr-4 py-2.5 border border-[#D0D5E3] rounded-lg text-sm text-gray-900 placeholder-gray-400 outline-none bg-gray-50 cursor-not-allowed">
        </div>
    </div>

    <div>
        <label for="password" class="block text-sm font-semibold text-gray-600 mb-1.5">
            New password <span class="text-red-500">*</span>
        </label>
        <div class="relative">
            <i class="ph ph-lock-simple absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="password" type="password" name="password" required
                   class="w-full pl-11 pr-11 py-2.5 border border-[#D0D5E3] rounded-lg text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8]"
                   placeholder="Min 8 chars: letters & numbers">
            <button type="button" onclick="togglePassword('password')" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-gray-400 hover:text-gray-600 transition-colors" style="border:none;background:none;cursor:pointer;">
                <i class="ph ph-eye" id="password_icon"></i>
            </button>
        </div>
    </div>

    <div>
        <label for="password_confirmation" class="block text-sm font-semibold text-gray-600 mb-1.5">
            Confirm new password <span class="text-red-500">*</span>
        </label>
        <div class="relative">
            <i class="ph ph-lock-simple absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
            <input id="password_confirmation" type="password" name="password_confirmation" required
                   class="w-full pl-11 pr-4 py-2.5 border border-[#D0D5E3] rounded-lg text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8]">
        </div>
    </div>

    <button type="submit" class="w-full py-2.5 text-white rounded-lg font-bold text-sm transition-colors"
            style="background:#5F6299;" onmouseover="this.style.background='#4E5186'" onmouseout="this.style.background='#5F6299'">
        <i class="ph ph-key mr-2"></i> Reset Password
    </button>
</form>

<div class="mt-10 text-center">
    <p class="text-gray-500 text-sm">
        Remembered it?
        <a href="{{ route('login') }}" class="text-[#2F5D5B] hover:text-[#244A48] font-semibold transition-colors">Sign in</a>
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