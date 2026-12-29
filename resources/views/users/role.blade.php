@extends('layouts.app')
@section('title', ($role->exists ? $role->name : 'New role').' - FedhaDesk')
@section('content')
<x-page-head :title="$role->exists ? $role->name : 'New role'" back="Roles" :backUrl="route('users.roles')" />
<form method="POST" action="{{ $role->exists ? route('users.roles.update', $role) : route('users.roles.store') }}" class="space-y-4">@csrf @if($role->exists) @method('PUT') @endif
    <section class="card p-5"><div class="grid sm:grid-cols-2 gap-4"><x-field label="Name" name="name" required><x-form.input id="name" name="name" maxlength="100" :value="old('name', $role->name)" placeholder="Branch manager" required /></x-field><x-field label="Description" name="description"><x-form.input id="description" name="description" maxlength="255" :value="old('description', $role->description)" /></x-field></div>
        @if($role->exists)<label class="flex items-center gap-3 text-sm mt-4"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $role->is_active))> In use. When it is off, staff with this role can do nothing.</label>@endif</section>
    <div class="grid md:grid-cols-2 gap-4 items-start">
        @foreach($groups as $group => $abilities)<fieldset class="card p-5 min-w-0"><legend class="sr-only">{{ $group }}</legend><h2 class="font-semibold mb-3">{{ $group }}</h2>
            @foreach($abilities as $ability => $label)@php $may = in_array($ability, $mine, true); @endphp<label class="flex items-start gap-3 text-sm py-1.5 {{ $may ? '' : 'text-gray-500' }}"><input type="checkbox" name="abilities[]" value="{{ $ability }}" class="mt-0.5" @checked(in_array($ability, $chosen, true)) @disabled(! $may)> {{ $label }}{{ $may ? '' : ' (you may not do this yourself)' }}</label>@endforeach
        </fieldset>@endforeach
    </div>
    <button type="submit" class="kade-btn kade-btn-primary">Save role</button>
</form>
@endsection
