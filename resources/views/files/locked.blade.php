@extends('layouts.app')
@section('title', 'Locked - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<section class="card lock-card"><span class="lock-mark"><i class="ph-fill ph-lock-key"></i></span>
    <h1 class="text-xl font-semibold mt-4">{{ $name }}</h1><p class="text-sm text-gray-600 mt-1">This {{ $kind }} is closed with a code number.</p>
    <form method="POST" action="{{ route('files.locks.open', [$kind, $holder->id]) }}" class="mt-5 space-y-3" data-audit>@csrf
        <label class="sr-only" for="code">Code number</label><input id="code" type="password" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="8" autocomplete="off" class="kade-input lock-code" placeholder="••••" autofocus required>@error('code')<p class="form-error">{{ $message }}</p>@enderror
        <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="ph ph-lock-key-open"></i> Open</button></form>
    <p class="text-xs text-gray-600 mt-4">It stays open for {{ \App\Services\OfficeLocks::MINUTES }} minutes, and that you opened it is written down.@if($holder->locker) The code was put by {{ $holder->locker->name }}.@endif</p>
    @if($manages)<button type="button" class="text-sm font-semibold text-[#4E5186] hover:underline mt-3" onclick="openModal('lock')">Nobody knows the code any more? Put a new one</button>@endif
    <a href="{{ url()->previous() === url()->current() ? route('files.index') : url()->previous() }}" class="kade-btn kade-btn-outline kade-btn-sm mt-5"><i class="ph ph-arrow-left"></i> Back</a></section>
@if($manages)<x-modal id="lock" icon="ph-lock-key" title="A new code" :subtitle="$name"><form method="POST" action="{{ route('files.locks.set', [$kind, $holder->id]) }}" class="space-y-4">@csrf
    <p class="text-sm text-gray-600">The old code stops working. It is written down that you changed it, and whoever put the old one is told.</p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="New code" name="lock_code_new" hint="4 to 8 numbers" required><x-form.input type="password" id="lock_code_new" name="code" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password" class="lock-code" required /></x-field><x-field label="Write it again" name="lock_code_again" required><x-form.input type="password" id="lock_code_again" name="again" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" autocomplete="new-password" class="lock-code" required /></x-field></div>@include('vicoba._foot', ['id' => 'lock', 'label' => 'Put the new code'])</form></x-modal>@endif
@endsection
