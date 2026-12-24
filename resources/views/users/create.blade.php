@extends('layouts.app')

@section('title', $editing ? 'Edit User' : 'Add User')

@section('content')
<div class="max-w-2xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-gray-900">{{ $editing ? 'Edit User' : 'Add New User' }}</h1>
        <a href="{{ route('users.index') }}" class="kade-btn kade-btn-outline">
            Back
        </a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <div class="space-y-4">
                    <div>
                        <label for="name" class="form-label">Full Name</label>
                        <x-form.input type="text" name="name" id="name" value="{{ old('name', $user->name ?? '') }}" required />
                        @error('name')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="form-label">Email</label>
                        <x-form.input type="email" name="email" id="email" value="{{ old('email', $user->email ?? '') }}" required />
                        @error('email')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="phone" class="form-label">Phone</label>
                        <x-form.input type="tel" name="phone" id="phone" value="{{ old('phone', $user->phone ?? '') }}" />
                        @error('phone')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="form-label">{{ $editing ? 'New password (leave empty to keep the old one)' : 'Password' }}</label>
                        <x-form.input type="password" name="password" id="password" autocomplete="new-password" :required="! $editing" />
                        <p class="text-xs text-gray-600 mt-1">At least 8 characters with a small letter, a capital letter and a number.</p>
                        @error('password')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="form-label">Confirm Password</label>
                        <x-form.input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" :required="! $editing" />
                    </div>

                    <div>
                        <label for="branch_id" class="form-label">Branch</label>
                        <x-form.select name="branch_id" id="branch_id">
                            <option value="">Select Branch</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" {{ old('branch_id', $user->branch_id ?? '') == $branch->id ? 'selected' : '' }}>
                                    {{ $branch->name }}
                                </option>
                            @endforeach
                        </x-form.select>
                        @error('branch_id')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="form-label">Role</label>
                        <div class="space-y-2">
                            @foreach($roles as $role)
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="role_id" value="{{ $role->id }}" required
                                        {{ (string) old('role_id', $currentRoles[0] ?? '') === (string) $role->id ? 'checked' : '' }}
                                        class="border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                                    <span class="text-sm text-gray-700">{{ $role->name }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('role_id')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    @if(auth()->user()->isAdministrator() && ! \App\Support\Tenant::institution()?->isInsurer())
                    <x-field label="Largest loan they may approve (TZS)" name="approval_limit" hint="Leave empty for no limit. It only matters for roles that approve loans." :error="$errors->first('approval_limit')">
                        <x-form.input type="number" name="approval_limit" id="approval_limit" min="0" step="any" value="{{ old('approval_limit', $user->approval_limit) }}" />
                    </x-field>

                    <div>
                        <label class="flex items-start gap-2">
                            <input type="hidden" name="branch_only" value="0">
                            <input type="checkbox" name="branch_only" value="1" @checked(old('branch_only', $user->branch_only)) class="mt-0.5 rounded border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                            <span class="text-sm text-gray-700">Sees only their own branch<span class="block text-xs text-gray-600">Clients, loans, savings and reports of other branches are hidden. Directors always see everything.</span></span>
                        </label>
                    </div>
                    @endif

                    <div>
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1"
                                {{ old('is_active', $user->is_active ?? true) ? 'checked' : '' }}
                                class="rounded border-gray-300 text-[#4E5186] focus:ring-[#6E72A8]">
                            <span class="text-sm text-gray-700">User is active</span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 mt-6">
                    <a href="{{ route('users.index') }}" class="kade-btn kade-btn-outline">Cancel</a>
                    <button type="submit" class="kade-btn kade-btn-primary">
                        {{ $editing ? 'Update User' : 'Save User' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($editing && $user->usesTwoFactor())
        <div class="card mt-6">
            <div class="card-body flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-600 max-w-md"><strong class="text-gray-900">Two-step sign-in is on.</strong> If {{ $user->name }} lost the phone, turn it off so they can sign in and set it up again.</p>
                <form method="POST" action="{{ route('users.two_factor.reset', $user) }}" onsubmit="return confirm('Turn off two-step sign-in for this user?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Turn off</button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
