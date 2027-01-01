@extends('layouts.app')

@section('title', $editing ? 'Edit User' : 'Add User')

@section('content')
<x-page-head :title="$editing ? 'Edit '.e($user->name) : 'Add user'" back="1" :backUrl="route('users.index')" />

<form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif
    <x-steps save="Save user" :drafts="! $editing" :filled="(bool) $editing">
        <x-section icon="ph-user" title="Person">
            <div class="grid sm:grid-cols-2 gap-5">
                <div class="sm:col-span-2"><x-field label="Full name" name="name" required :error="$errors->first('name')"><x-form.input name="name" id="name" :value="old('name', $user->name ?? '')" required /></x-field></div>
                <x-field label="Email" name="email" required :error="$errors->first('email')" hint="They sign in with it"><x-form.input type="email" name="email" id="email" :value="old('email', $user->email ?? '')" required /></x-field>
                <x-field label="Phone" name="phone" :error="$errors->first('phone')"><x-form.input type="tel" name="phone" id="phone" :value="old('phone', $user->phone ?? '')" /></x-field>
            </div>
        </x-section>

        <x-section icon="ph-identification-badge" :title="$branches->isEmpty() ? 'Role' : 'Role and branch'" subtitle="What this person can see and do">
            <div class="space-y-5">
                <fieldset>
                    <legend class="form-label">Role <span class="req">*</span></legend>
                    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
                        @foreach($roles as $role)
                            <label class="reg-option !items-center !py-3"><input type="radio" name="role_id" value="{{ $role->id }}" required @checked((string) old('role_id', $currentRoles[0] ?? '') === (string) $role->id) class="!mt-0"><b>{{ $role->name }}</b></label>
                        @endforeach
                    </div>
                    @error('role_id')<p class="form-error">{{ $message }}</p>@enderror
                </fieldset>
                <div class="grid sm:grid-cols-2 gap-5">
                    @if($branches->isNotEmpty())<x-field label="Branch" name="branch_id" :error="$errors->first('branch_id')"><x-form.select name="branch_id" id="branch_id"><option value="">Choose</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id', $user->branch_id ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field> @endif
                    @if(\App\Support\Tenant::currentId() && auth()->user()->isAdministrator() && ! \App\Support\Tenant::institution()?->isInsurer())
                        <x-field label="Largest loan they may approve (TZS)" name="approval_limit" hint="Leave empty for no limit. It only matters for roles that approve loans." :error="$errors->first('approval_limit')"><x-form.input type="number" name="approval_limit" id="approval_limit" min="0" step="any" :value="old('approval_limit', $user->approval_limit)" /></x-field>
                        <label class="reg-option sm:col-span-2"><input type="hidden" name="branch_only" value="0"><input type="checkbox" name="branch_only" value="1" @checked(old('branch_only', $user->branch_only)) class="rounded border-gray-300"><span><b>Sees only their own branch</b><span class="block text-sm text-gray-600 mt-0.5">Clients, loans, savings and reports of other branches are hidden. Directors always see everything.</span></span></label>
                    @endif
                </div>
            </div>
        </x-section>

        <x-section icon="ph-lock-key" title="Sign-in" :subtitle="$editing ? 'Leave the password empty to keep the old one' : null">
            <div class="grid sm:grid-cols-2 gap-5">
                <x-field :label="$editing ? 'New password' : 'Password'" name="password" :required="! $editing" :error="$errors->first('password')" hint="At least 10 characters with a small letter, a capital letter and a number."><x-form.input type="password" name="password" id="password" autocomplete="new-password" :required="! $editing" /></x-field>
                <x-field label="Password again" name="password_confirmation" :required="! $editing"><x-form.input type="password" name="password_confirmation" id="password_confirmation" autocomplete="new-password" :required="! $editing" /></x-field>
                <label class="reg-option sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active ?? true)) class="rounded border-gray-300"><span><b>Can sign in</b><span class="block text-sm text-gray-600 mt-0.5">Untick it when the person leaves. Their work stays in the records.</span></span></label>
            </div>
        </x-section>
    </x-steps>
</form>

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
@endsection
