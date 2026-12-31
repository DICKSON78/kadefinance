@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <x-hero :of="$user" :title="$user->name" :level="1" :over="$user->institution?->name ?? 'FedhaDesk platform'" :facts="[['ph-identification-badge', $user->roles->pluck('name')->implode(', ')], ['ph-buildings', $user->branch?->name], ['ph-envelope-simple', $user->email], ['ph-phone', $user->phone], ['ph-calendar-blank', 'Since '.$user->created_at->format('d M Y')]]" />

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
