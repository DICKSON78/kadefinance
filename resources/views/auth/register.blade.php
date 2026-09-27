@extends('layouts.auth')

@section('title', 'KADEFinance - Create Account')

@section('auth-width', 'max-w-2xl')

@section('content')
@php
    $errStep = 0;
    if ($errors->hasAny(['branch_name', 'branch_address', 'branch_phone', 'branch_email', 'branches'])) {
        $errStep = 1;
    } elseif ($errors->hasAny(['name', 'username', 'email', 'phone', 'password', 'password_confirmation'])) {
        $errStep = 2;
    }
@endphp

<!-- Logo -->
<div class="text-center mb-[3px]">
    <a href="{{ route('login') }}" class="inline-flex items-center">
        <div class="w-12 h-12 rounded-full border-2 border-[#e8b44c] bg-white overflow-hidden flex items-center justify-center" style="box-shadow:0 4px 12px rgba(232,180,76,.5), 0 2px 6px rgba(0,0,0,.15);">
            <img src="/images/icon_gold.svg" alt="KADEFinance" class="w-6 h-6">
        </div>
    </a>
</div>

<!-- Header -->
<div class="text-center mb-8">
    <h2 class="text-lg font-black mb-3 leading-tight" style="letter-spacing:-.5px;text-shadow:0 1px 2px rgba(128,0,32,.18);">
        <span class="text-[#d99a2b]">KADE</span><span class="text-[#800020]">Finance</span>
    </h2>
    <p class="text-[10px] font-bold text-[#800020] uppercase tracking-[3px] mb-3">Create Your Account</p>
    <h1 class="text-4xl font-black text-gray-600 mb-3">Register Your Institution</h1>
    <p id="stepLabel" class="text-gray-500 text-lg">Step 1 of 4 — Tell us about your institution</p>

    <!-- Step Indicator -->
    <div id="regProgress" class="flex items-center justify-center gap-2 mt-6">
        @php $stepLabels = ['Tell us about your institution', 'Confirm location & add branches', 'Create the administrator account', 'Review & finish']; @endphp
        @foreach($stepLabels as $i => $label)
            <button type="button" class="reg-step-ind" data-step="{{ $i }}" style="border:none;background:none;padding:0;">
                <div class="flex items-center gap-2">
                    <span class="reg-step-num w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold" style="color:#fff;background:#d1d5db;">{{ $i + 1 }}</span>
                </div>
            </button>
            @if(!$loop->last)
                <span class="reg-step-line" style="width:1rem;height:2px;background:#e5e7eb;border-radius:9999px;"></span>
            @endif
        @endforeach
    </div>
</div>

<!-- Display Errors -->
@if($errors->any())
<div class="bg-red-50 border border-red-200 rounded-2xl p-4 mb-6">
    <div class="flex items-center mb-2">
        <i class="fas fa-exclamation-circle mr-2 text-red-600"></i>
        <span class="font-semibold text-red-600 text-sm">There are errors in the form:</span>
    </div>
    <ul class="list-disc list-inside ml-4 text-sm">
        @foreach($errors->all() as $error)
            <li class="text-red-600">{{ $error }}</li>
        @endforeach
    </ul>
</div>
@endif

<!-- Registration Form -->
<form id="regForm" method="POST" action="{{ route('register.post') }}" class="space-y-5">
    @csrf

    {{-- ============ STEP 1: INSTITUTION ============ --}}
    <div class="reg-step space-y-5">
        <div>
            <label for="institution_name" class="block text-sm font-semibold text-gray-600 mb-1.5">
                Institution / MFI / SACCO name <span class="text-red-500">*</span>
            </label>
            <div class="relative">
                <i class="fas fa-landmark absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="institution_name" id="institution_name" value="{{ old('institution_name') }}" required
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                       placeholder="e.g. Kiva Savings & Credit Co-op">
            </div>
            @error('institution_name')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="institution_type" class="block text-sm font-semibold text-gray-600 mb-1.5">
                    Institution type (MFI tier) <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <i class="fas fa-tags absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <select name="institution_type" id="institution_type" required
                            class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 outline-none bg-white appearance-none cursor-pointer transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
                        <option value="">Select type</option>
                        @foreach($institutionTypes as $type)
                            <option value="{{ $type->name }}" {{ old('institution_type') === $type->name ? 'selected' : '' }}>{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>
                @error('institution_type')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="bot_supervision" class="block text-sm font-semibold text-gray-600 mb-1.5">BOT supervision</label>
                <div class="relative">
                    <i class="fas fa-scale-balanced absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <select name="bot_supervision" id="bot_supervision"
                            class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 outline-none bg-white appearance-none cursor-pointer transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
                        <option value="">Select supervision</option>
                        @foreach($botSupervisions as $sup)
                            <option value="{{ $sup->name }}" {{ old('bot_supervision') === $sup->name ? 'selected' : '' }}>{{ $sup->name }}</option>
                        @endforeach
                    </select>
                </div>
                @error('bot_supervision')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="institution_phone" class="block text-sm font-semibold text-gray-600 mb-1.5">Institution phone</label>
                <div class="relative">
                    <i class="fas fa-phone absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="text" name="institution_phone" id="institution_phone" value="{{ old('institution_phone') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="+255 000 000 000">
                </div>
                @error('institution_phone')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="institution_email" class="block text-sm font-semibold text-gray-600 mb-1.5">Institution email</label>
                <div class="relative">
                    <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="email" name="institution_email" id="institution_email" value="{{ old('institution_email') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="info@institution.co.tz">
                </div>
                @error('institution_email')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="region_id" class="block text-sm font-semibold text-gray-600 mb-1.5">Region</label>
                <div class="relative">
                    <i class="fas fa-map absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <select name="region_id" id="region_id"
                            class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 outline-none bg-white appearance-none cursor-pointer transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
                        <option value="">Select region</option>
                        @foreach($regions as $region)
                            <option value="{{ $region->id }}" {{ old('region_id') == $region->id ? 'selected' : '' }}>{{ $region->name }}</option>
                        @endforeach
                    </select>
                </div>
                @error('region_id')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="district_id" class="block text-sm font-semibold text-gray-600 mb-1.5">District</label>
                <div class="relative">
                    <i class="fas fa-location-arrow absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <select name="district_id" id="district_id"
                            class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 outline-none bg-white appearance-none cursor-pointer transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
                        <option value="">Select district</option>
                        @foreach($regions as $region)
                            @foreach($region->districts as $district)
                                <option value="{{ $district->id }}" data-region="{{ $region->id }}" {{ old('district_id') == $district->id ? 'selected' : '' }}>{{ $district->name }}, {{ $region->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                @error('district_id')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="institution_address" class="block text-sm font-semibold text-gray-600 mb-1.5">Physical address</label>
            <div class="relative">
                <i class="fas fa-map-pin absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="institution_address" id="institution_address" value="{{ old('institution_address') }}"
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                       placeholder="Street, building, area">
            </div>
            @error('institution_address')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="tin_no" class="block text-sm font-semibold text-gray-600 mb-1.5">TIN number</label>
                <div class="relative">
                    <i class="fas fa-id-card absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="text" name="tin_no" id="tin_no" value="{{ old('tin_no') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="e.g. 123-456-789">
                </div>
                @error('tin_no')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="bot_license_no" class="block text-sm font-semibold text-gray-600 mb-1.5">BOT licence / registration no.</label>
                <div class="relative">
                    <i class="fas fa-certificate absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="text" name="bot_license_no" id="bot_license_no" value="{{ old('bot_license_no') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="e.g. MFI-000123">
                </div>
                @error('bot_license_no')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="bot_registration_date" class="block text-sm font-semibold text-gray-600 mb-1.5">BOT registration date</label>
            <div class="relative">
                <i class="fas fa-calendar absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="date" name="bot_registration_date" id="bot_registration_date" value="{{ old('bot_registration_date') }}"
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
            </div>
            @error('bot_registration_date')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- ============ STEP 2: LOCATION & BRANCHES ============ --}}
    <div class="reg-step space-y-5" style="display:none;">
        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <h4 class="text-sm font-semibold text-gray-800 mb-3 flex items-center">
                <i class="fas fa-building text-[#800020] mr-2"></i> Head Office Branch
            </h4>
            <div class="space-y-4">
                <div>
                    <label for="branch_name" class="block text-sm font-semibold text-gray-600 mb-1.5">
                        Head office / main branch name <span class="text-red-500">*</span>
                    </label>
                    <div class="relative">
                        <i class="fas fa-building absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                        <input type="text" name="branch_name" id="branch_name" value="{{ old('branch_name') ?: 'Head Office' }}" required
                               class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                    </div>
                    @error('branch_name')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="branch_phone" class="block text-sm font-semibold text-gray-600 mb-1.5">Branch phone</label>
                        <div class="relative">
                            <i class="fas fa-phone absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                            <input type="text" name="branch_phone" id="branch_phone" value="{{ old('branch_phone') }}"
                                   class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                        </div>
                    </div>
                    <div>
                        <label for="branch_email" class="block text-sm font-semibold text-gray-600 mb-1.5">Branch email</label>
                        <div class="relative">
                            <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                            <input type="email" name="branch_email" id="branch_email" value="{{ old('branch_email') }}"
                                   class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                        </div>
                    </div>
                </div>
                <div>
                    <label for="branch_address" class="block text-sm font-semibold text-gray-600 mb-1.5">Branch address</label>
                    <div class="relative">
                        <i class="fas fa-map-pin absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                        <input type="text" name="branch_address" id="branch_address" value="{{ old('branch_address') }}"
                               class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between mb-2">
                <p class="block text-sm font-semibold text-gray-600">Additional branches</p>
                <button type="button" id="addBranch" class="px-4 py-2 border border-gray-200 rounded-xl text-xs font-semibold text-gray-500 hover:bg-gray-50 transition-all inline-flex items-center gap-2">
                    <i class="fas fa-plus"></i> Add Branch
                </button>
            </div>
            <p class="text-xs text-gray-400">
                <i class="fas fa-info-circle"></i> Optional. You can add more branches anytime from Settings.
            </p>
        </div>

        <div id="branchRows" class="space-y-4">
            @if(old('branches'))
                @foreach(old('branches') as $i => $b)
                    @include('auth._branch_row', ['index' => $i, 'b' => $b])
                @endforeach
            @endif
        </div>

        <template id="branchRowTemplate">
            <div class="branch-row bg-gray-50 border border-gray-200 rounded-xl p-4">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-sm font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-code-branch text-[#800020] mr-2"></i> Branch
                    </h4>
                    <button type="button" class="remove-branch text-red-600 hover:text-red-800" style="background:none;border:none;cursor:pointer;">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch name <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <i class="fas fa-code-branch absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                            <input type="text" name="branches[__IDX__][name]" class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white" placeholder="e.g. Mwanza Branch">
                        </div>
                    </div>
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch phone</label>
                            <div class="relative">
                                <i class="fas fa-phone absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                                <input type="text" name="branches[__IDX__][phone]" class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch email</label>
                            <div class="relative">
                                <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                                <input type="email" name="branches[__IDX__][email]" class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-600 mb-1.5">Branch address</label>
                        <div class="relative">
                            <i class="fas fa-map-pin absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                            <input type="text" name="branches[__IDX__][address]" class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] bg-white">
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- ============ STEP 3: ADMINISTRATOR ============ --}}
    <div class="reg-step space-y-5" style="display:none;">
        <div>
            <label for="name" class="block text-sm font-semibold text-gray-600 mb-1.5">
                Full name <span class="text-red-500">*</span>
            </label>
            <div class="relative">
                <i class="fas fa-user absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="name" id="name" value="{{ old('name') }}" required
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                       placeholder="e.g. Grace Mushi">
            </div>
            @error('name')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="email" class="block text-sm font-semibold text-gray-600 mb-1.5">
                    Email address <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <i class="fas fa-envelope absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="email" name="email" id="email" value="{{ old('email') }}" required
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="you@institution.co.tz">
                </div>
                @error('email')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="username" class="block text-sm font-semibold text-gray-600 mb-1.5">Username (optional)</label>
                <div class="relative">
                    <i class="fas fa-at absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="text" name="username" id="username" value="{{ old('username') }}"
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="e.g. gmushi">
                </div>
                @error('username')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>
        </div>

        <div>
            <label for="phone" class="block text-sm font-semibold text-gray-600 mb-1.5">Phone</label>
            <div class="relative">
                <i class="fas fa-phone absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                <input type="text" name="phone" id="phone" value="{{ old('phone') }}"
                       class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                       placeholder="+255 700 000 000">
            </div>
            @error('phone')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
        </div>

        <div class="grid md:grid-cols-2 gap-5">
            <div>
                <label for="password" class="block text-sm font-semibold text-gray-600 mb-1.5">
                    Password <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <i class="fas fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="password" name="password" id="password" required
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]"
                           placeholder="Min 8 chars: letters & numbers">
                </div>
                @error('password')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-semibold text-gray-600 mb-1.5">
                    Confirm password <span class="text-red-500">*</span>
                </label>
                <div class="relative">
                    <i class="fas fa-lock absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
                    <input type="password" name="password_confirmation" id="password_confirmation" required
                           class="w-full pl-11 pr-4 py-3 border border-gray-200 rounded-xl text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]">
                </div>
            </div>
        </div>
    </div>

    {{-- ============ STEP 4: REVIEW ============ --}}
    <div class="reg-step space-y-4" style="display:none;">
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
            <div class="flex items-start">
                <div class="h-10 w-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3 shrink-0">
                    <i class="fas fa-info-circle text-blue-600"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-gray-800 text-sm mb-1">What happens next</h4>
                    <p class="text-sm text-gray-600">Your institution is created instantly and you get access to KADEFinance with <strong>5 days free</strong> — no card required. Add members, loans and savings right away.</p>
                </div>
            </div>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <h4 class="font-semibold text-gray-800 text-sm mb-3 flex items-center">
                <i class="fas fa-landmark text-[#800020] mr-2"></i> Institution
            </h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                @php
                    $reviewItems = [
                        ['Name', 'rv-institution'], ['Type', 'rv-type'], ['Phone', 'rv-iphone'],
                        ['Email', 'rv-iemail'], ['Location', 'rv-location'], ['Address', 'rv-address'],
                        ['TIN', 'rv-tin'], ['BOT licence', 'rv-bot'],
                    ];
                @endphp
                @foreach($reviewItems as $item)
                    <div>
                        <span class="text-gray-500">{{ $item[0] }}:</span>
                        <span id="{{ $item[1] }}" class="font-medium text-gray-900 ml-1">-</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <h4 class="font-semibold text-gray-800 text-sm mb-3 flex items-center">
                <i class="fas fa-code-branch text-[#800020] mr-2"></i> Branches
            </h4>
            <div id="rv-branches" class="text-sm space-y-1 text-gray-700">-</div>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <h4 class="font-semibold text-gray-800 text-sm mb-3 flex items-center">
                <i class="fas fa-user text-[#800020] mr-2"></i> Administrator
            </h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                @php
                    $adminItems = [['Name', 'rv-name'], ['Email', 'rv-email'], ['Phone', 'rv-phone'], ['Password', 'rv-password']];
                @endphp
                @foreach($adminItems as $item)
                    <div>
                        <span class="text-gray-500">{{ $item[0] }}:</span>
                        <span id="{{ $item[1] }}" class="font-medium text-gray-900 ml-1">-</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex items-start">
            <input type="checkbox" id="terms" required class="mt-1 h-4 w-4 rounded border-gray-300 text-[#800020] focus:ring-[#800020] bg-white">
            <label for="terms" class="ml-2 text-sm text-gray-500">
                I confirm the details above are accurate and I am authorized to register this institution.
            </label>
        </div>
        <p class="text-xs text-gray-400">
            By registering you agree to the
            <a href="{{ route('terms') }}" class="text-gray-500 hover:text-[#800020] underline">Terms of Service</a>
            and
            <a href="{{ route('privacy') }}" class="text-gray-500 hover:text-[#800020] underline">Privacy Policy</a>.
        </p>
    </div>

    <!-- Navigation Buttons -->
    <div class="flex items-center justify-between gap-3 pt-2 mt-4 border-t border-gray-100">
        <button type="button" id="regBack" onclick="changeStep(-1)" style="display:none;" class="px-6 py-3 border border-gray-200 rounded-xl text-sm font-semibold text-gray-500 hover:bg-gray-50 transition-all inline-flex items-center gap-2">
            <i class="fas fa-arrow-left"></i>
            <span>Back</span>
        </button>
        <button type="button" id="regNext" onclick="changeStep(1)" class="ml-auto px-8 py-3 text-white rounded-xl font-bold text-sm transition-all duration-200 shadow-md hover:shadow-lg inline-flex items-center gap-2"
                style="background:#800020;" onmouseover="this.style.background='#630018'" onmouseout="this.style.background='#800020'">
            <span>Continue</span>
            <i class="fas fa-arrow-right"></i>
        </button>
        <button type="submit" id="regSubmit" style="display:none;background:#800020;" class="ml-auto px-8 py-3 text-white rounded-xl font-bold text-sm transition-all duration-200 shadow-md hover:shadow-lg inline-flex items-center gap-2"
                onmouseover="this.style.background='#630018'" onmouseout="this.style.background='#800020'">
            <i class="fas fa-rocket"></i>
            <span>Create Account & Start Trial</span>
        </button>
    </div>

    <p class="text-center text-xs text-gray-400 mt-2 mb-0">
        <i class="fas fa-gift mr-1"></i> 5 days free. No card required. No commitment.
    </p>
</form>

<!-- Login Link -->
<div class="mt-8 text-center">
    <p class="text-gray-500 text-sm">
        Already have an account?
        <a href="{{ route('login') }}" class="text-[#800020] hover:text-[#630018] font-semibold transition-colors">Sign in</a>
    </p>
</div>

<!-- Validation Modal -->
<div id="validationModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0" style="background:rgba(26,10,14,.55);backdrop-filter:blur(2px);" onclick="hideValidationModal()"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl p-8 max-w-sm w-full text-center">
        <div class="w-16 h-16 rounded-full mx-auto mb-4 flex items-center justify-center" style="background:rgba(232,180,76,.15);border:2px solid #e8b44c;box-shadow:0 4px 12px rgba(232,180,76,.4);">
            <i class="fas fa-exclamation-triangle" style="color:#d99a2b;font-size:1.6rem;"></i>
        </div>
        <h3 class="text-xl font-black text-gray-800 mb-2">Almost there</h3>
        <p class="text-sm text-gray-500 mb-6">Please fill all required fields marked with <span class="text-red-500 font-semibold">*</span> before continuing.</p>
        <button type="button" onclick="hideValidationModal()" class="w-full px-6 py-3 rounded-xl font-bold text-sm text-white transition-all duration-200 shadow-md hover:shadow-lg"
                style="background:#800020;" onmouseover="this.style.background='#630018'" onmouseout="this.style.background='#800020'">
            Got it
        </button>
    </div>
</div>

<script>
let current = {{ $errStep }};
const totalSteps = 4;

const stepLabels = {
    1: 'Step 1 of 4 — Tell us about your institution',
    2: 'Step 2 of 4 — Confirm location and add branches',
    3: 'Step 3 of 4 — Create the administrator account',
    4: 'Step 4 of 4 — Review and finish your free trial setup'
};

function paint() {
    const steps = document.querySelectorAll('.reg-step');
    steps.forEach((s, i) => s.style.display = (i === current) ? 'block' : 'none');

    const indicators = document.querySelectorAll('.reg-step-num');
    indicators.forEach((num, i) => {
        const active = i <= current, done = i < current;
        if (done) { num.style.background = '#800020'; num.innerHTML = '<i class="fas fa-check text-sm"></i>'; }
        else if (active) { num.style.background = '#800020'; num.style.boxShadow = '0 0 0 3px rgba(232,180,76,.45), 0 2px 8px rgba(0,0,0,.15)'; num.innerHTML = (i + 1); }
        else { num.style.background = '#e5e7eb'; num.style.boxShadow = 'none'; num.innerHTML = (i + 1); }
    });

    document.querySelectorAll('.reg-step-line').forEach((l, i) => {
        l.style.background = (i < current) ? '#800020' : '#e5e7eb';
    });

    document.getElementById('regBack').style.display = (current === 0 || current === totalSteps - 1) ? 'none' : 'inline-flex';
    document.getElementById('regNext').style.display = (current === totalSteps - 1) ? 'none' : 'inline-flex';
    document.getElementById('regSubmit').style.display = (current === totalSteps - 1) ? 'inline-flex' : 'none';

    document.getElementById('stepLabel').textContent = stepLabels[current + 1];

    if (current === totalSteps - 1) updateSummary();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function changeStep(direction) {
    if (direction === 1 && !validateStep(current)) {
        showValidationModal();
        return;
    }
    current += direction;
    if (current < 0) current = 0;
    if (current > totalSteps - 1) current = totalSteps - 1;
    paint();
}

function showValidationModal() {
    document.getElementById('validationModal').style.display = 'flex';
}

function hideValidationModal() {
    document.getElementById('validationModal').style.display = 'none';
}

function validateStep(step) {
    const stepElement = document.querySelectorAll('.reg-step')[step];
    const requiredFields = stepElement.querySelectorAll('[required]');
    let isValid = true;
    requiredFields.forEach(field => {
        if (!field.value.trim()) {
            field.classList.add('border-red-500');
            isValid = false;
        } else {
            field.classList.remove('border-red-500');
        }
    });
    return isValid;
}

// Step indicator click (can go back)
document.querySelectorAll('.reg-step-ind').forEach(ind => ind.addEventListener('click', function () {
    const i = parseInt(this.dataset.step, 10);
    if (i <= current) { current = i; paint(); }
}));

function updateSummary() {
    const f = document.getElementById('regForm');
    const val = (n) => { const el = f.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; };
    const selText = (n) => { const el = f.querySelector('[name="' + n + '"]'); return el && el.options ? (el.options[el.selectedIndex] || {}).text || '' : ''; };

    document.getElementById('rv-institution').textContent = val('institution_name') || '-';
    document.getElementById('rv-type').textContent = val('institution_type') || '-';
    document.getElementById('rv-iphone').textContent = val('institution_phone') || '-';
    document.getElementById('rv-iemail').textContent = val('institution_email') || '-';
    const district = selText('district_id');
    const region = selText('region_id');
    document.getElementById('rv-location').textContent = (district || region) ? (district || region) : '-';
    document.getElementById('rv-address').textContent = val('institution_address') || '-';
    document.getElementById('rv-tin').textContent = val('tin_no') || '-';
    document.getElementById('rv-bot').textContent = val('bot_license_no') || '-';

    const branches = [];
    const hqName = val('branch_name') || 'Head Office';
    const hqAddr = val('branch_address'), hqPhone = val('branch_phone'), hqEmail = val('branch_email');
    branches.push(hqName + (hqAddr || hqPhone || hqEmail ? ' — ' + [hqAddr, hqPhone, hqEmail].filter(Boolean).join(', ') : ''));
    document.querySelectorAll('.branch-row').forEach((row) => {
        const n = (row.querySelector('input[name$="[name]"]') || {}).value;
        if (n) {
            const others = Array.from(row.querySelectorAll('input[name$="[address]"], input[name$="[phone]"], input[name$="[email]"]'))
                .map(i => i.value.trim()).filter(Boolean).join(', ');
            branches.push(n + (others ? ' — ' + others : ''));
        }
    });
    document.getElementById('rv-branches').innerHTML = branches.map(b => '<div><i class="fas fa-code-branch mr-1" style="color:#800020;"></i>' + b.replace(/</g, '&lt;') + '</div>').join('');

    document.getElementById('rv-name').textContent = val('name') || '-';
    document.getElementById('rv-email').textContent = val('email') || '-';
    document.getElementById('rv-phone').textContent = val('phone') || '-';
    document.getElementById('rv-password').textContent = val('password') ? '••••••••' : '-';
}

// District filter by region
const regionSel = document.getElementById('region_id');
const districtSel = document.getElementById('district_id');
function filterDistricts() {
    const rid = regionSel.value;
    districtSel.value = '';
    Array.from(districtSel.options).forEach(o => {
        o.hidden = o.value !== '' && o.dataset.region !== rid;
    });
}
regionSel.addEventListener('change', filterDistricts);

// Dynamic branch rows
const template = document.getElementById('branchRowTemplate');
const rows = document.getElementById('branchRows');
let rowIndex = {{ (old('branches') ? count(old('branches')) : 0) }};
document.getElementById('addBranch').addEventListener('click', () => {
    const frag = template.content.cloneNode(true);
    frag.querySelectorAll('[name]').forEach((el) => { el.name = el.name.replace('__IDX__', rowIndex); });
    rows.appendChild(frag);
    rowIndex++;
});
rows.addEventListener('click', (e) => {
    const btn = e.target.closest('.remove-branch');
    if (btn) btn.closest('.branch-row').remove();
});

paint();
</script>
@endsection