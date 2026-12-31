@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">My Profile</h1>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Personal Information</h2>
        </div>
        <div class="card-body">
            <div class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-gray-500">Name</p>
                        <p class="font-medium text-gray-900">{{ $user->name }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Email</p>
                        <p class="font-medium text-gray-900">{{ $user->email }}</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-gray-500">Role</p>
                        <div class="flex flex-wrap gap-1 mt-1">
                            @foreach($user->roles as $role)
                                <span class="cell-pill role-pill"><i class="ph-fill ph-user-circle"></i>{{ $role->name }}</span>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Branch</p>
                        <p class="font-medium text-gray-900">{{ $user->branch->name ?? 'Not assigned' }}</p>
                    </div>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Registration Date</p>
                    <p class="font-medium text-gray-900">{{ $user->created_at->format('d/m/Y') }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Change Password</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('users.password') }}">
                @csrf

                <div class="space-y-4">
                    <div>
                        <label for="old_password" class="form-label">Old Password</label>
                        <x-form.input type="password" name="old_password" id="old_password" required />
                        @error('old_password')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new_password" class="form-label">New Password</label>
                        <x-form.input type="password" name="new_password" id="new_password" required />
                        @error('new_password')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new_password_confirmation" class="form-label">Confirm New Password</label>
                        <x-form.input type="password" name="new_password_confirmation" id="new_password_confirmation" required />
                    </div>
                </div>

                <div class="flex items-center justify-end mt-6">
                    <button type="submit" class="kade-btn kade-btn-primary">
                        Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    @include('settings._two_factor')
    @include('settings._work_accounts')
</div>
@endsection
