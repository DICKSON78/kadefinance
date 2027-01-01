@extends('layouts.app')
@section('title', $institution->name.' - FedhaDesk')
@section('content')
@php
    $names = ['users_limit' => ['ph-user-gear', 'Users'], 'branches_limit' => ['ph-buildings', 'Branches'], 'clients_limit' => ['ph-users-three', 'Clients']];
    $mailOn = filled($mail['smtp_host'] ?? null);
    $now = fn (string $key, string $usual = '') => old($key, $mail[$key] ?? $usual);
@endphp
<a href="{{ route('saas.institutions') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-[#4E5186] hover:underline mb-3"><i class="ph ph-arrow-left"></i> Institutions</a>
<x-hero :title="$institution->name" icon="ph-bank" :over="\App\Models\InstitutionType::ABOUT[$institution->mfi_tier][0] ?? 'Institution'" :status="$institution->is_active ? 'On' : 'Switched off'" :tone="$institution->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $institution->code], ['ph-phone', $institution->phone], ['ph-envelope-simple', $institution->email], ['ph-calendar-blank', 'Joined '.$institution->created_at?->format('d M Y')]]">
    <form method="POST" action="{{ route('saas.institutions.enter', $institution) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-sign-in"></i> Open their system</button></form>
    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('editInstitution')"><i class="ph ph-pencil-simple"></i> Edit</button>
    <form method="POST" action="{{ route('saas.institutions.toggle', $institution) }}" data-confirm="{{ $institution->is_active ? 'Switch off '.$institution->name.'? Its people can no longer sign in. Nothing is deleted.' : 'Switch on '.$institution->name.'? Its people can sign in again.' }}">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph {{ $institution->is_active ? 'ph-prohibit' : 'ph-power' }}"></i> {{ $institution->is_active ? 'Switch off' : 'Switch on' }}</button></form>
    <x-record-actions kind="institution" :record="$institution" :edit="false" labels />
</x-hero>

@if($asked)<div class="notice notice-info"><span class="flex-1"><strong>{{ $asked['by'] }} asks to connect {{ $asked['address'] }}</strong>{{ $asked['provider'] ? ', kept by '.$asked['provider'] : '' }}. Phone {{ $asked['phone'] }}.</span><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('mailServer')"><i class="ph ph-plugs-connected"></i> Connect it</button></div>@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    @foreach($names as $limit => [$icon, $name])@php [$many, $most] = $usage[$limit]; $free = $most >= PHP_INT_MAX; @endphp<x-stat-card :icon="$icon" :label="$name" :value="number_format($many)" :hint2="$free ? 'No limit in the plan' : 'Of '.number_format($most).' in the plan'" />@endforeach
    <x-stat-card icon="ph-paper-plane-tilt" label="Messages, 30 days" :value="number_format($sent)" :hint2="number_format($failed).' did not go out'" />
</div>

<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <div class="space-y-4 min-w-0">
        <section class="card"><div class="card-header"><h2 class="font-semibold">Invoices</h2></div><div class="overflow-x-auto">@include('saas._invoices', ['withInstitution' => false])</div></section>
        <section class="card p-5"><h2 class="font-semibold">Apps</h2><p class="text-sm text-gray-600 mb-4">What the plan gives, and what is switched on. Inside the institution the director decides who sees them.</p>
            <ul class="grid sm:grid-cols-2 gap-x-6">@foreach($apps as $key => $app)<li class="flex items-center gap-3 py-2.5 border-t border-[#EDF0F9]"><span class="app-mark app-mark-sm" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}"></i></span><span class="flex-1 min-w-0 text-sm font-medium">{{ $app['name'] }}</span>
                @if($app['core'])<span class="text-xs text-gray-600">Always on</span>@elseif(! $app['inPlan'])<span class="text-xs text-gray-600">Not in the plan</span>
                @else<form method="POST" action="{{ route('saas.apps.toggle') }}">@csrf<input type="hidden" name="institution_id" value="{{ $institution->id }}"><input type="hidden" name="app_key" value="{{ $key }}"><input type="hidden" name="installed" value="{{ $app['installed'] ? 0 : 1 }}"><label class="toggle"><input type="checkbox" @checked($app['installed']) onchange="this.form.submit()" aria-label="{{ $app['name'] }}"><i></i></label></form>@endif</li>@endforeach</ul></section>
    </div>
    <div class="space-y-4">
        <section class="card p-5"><h2 class="font-semibold mb-3">Plan</h2>@include('saas._plan')
            @if($subscription)<p class="text-sm text-gray-600 mt-3">TZS {{ number_format($subscription->price_per_month) }} a month, since {{ $subscription->start_date?->format('d M Y') }}.</p>@endif</section>
        <section class="card p-5"><h2 class="font-semibold mb-3">Whom to call</h2><ul class="space-y-3">@forelse($directors as $one)<li><x-person :of="$one" :sub="$one->email" />@if($one->phone)<a href="tel:{{ $one->phone }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#4E5186] mt-1.5"><i class="ph ph-phone"></i> {{ $one->phone }}</a>@endif</li>@empty<li class="text-sm text-gray-600">No director can sign in.</li>@endforelse</ul></section>
        <section class="card p-5"><h2 class="font-semibold mb-1">Mail server</h2><p class="text-sm text-gray-600 mb-3">{{ $mailOn ? 'Emails leave from '.(($mail['smtp_from_address'] ?? null) ?: ($mail['smtp_username'] ?? $mail['smtp_host'])).'.' : 'Not connected. They ask for it in their settings.' }}</p>
            <div class="flex flex-wrap gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('mailServer')"><i class="ph ph-plugs-connected"></i> {{ $mailOn ? 'Change' : 'Connect' }}</button>@if($mailOn)<form method="POST" action="{{ route('saas.institutions.mail.check', $institution) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Check it</button></form>@endif</div></section>
        <section class="card p-5 flex gap-3 !bg-[#EEF0FA]"><i class="ph-fill ph-lifebuoy text-xl text-[#5F6299]"></i><p class="text-sm text-gray-700">Open their system to see what they see and find a fault. Forms run and show their real error, but nothing is saved. Each visit is in their audit trail.</p></section>
    </div>
</div>
@include('saas._paid')

<x-modal id="editInstitution" icon="ph-pencil-simple" title="Edit institution" :subtitle="$institution->name" size="lg">
    <form method="POST" action="{{ route('saas.institutions.store') }}" class="space-y-5">@csrf<input type="hidden" name="id" value="{{ $institution->id }}">
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Name" name="name" required :error="$errors->first('name')"><x-form.input name="name" id="name" :value="old('name', $institution->name)" required /></x-field>
            <x-field label="Code" name="code" required :error="$errors->first('code')"><x-form.input name="code" id="code" :value="old('code', $institution->code)" required /></x-field>
            <x-field label="Phone" name="phone" :error="$errors->first('phone')"><x-form.input type="tel" name="phone" id="phone" :value="old('phone', $institution->phone)" /></x-field>
            <x-field label="Email" name="email" :error="$errors->first('email')"><x-form.input type="email" name="email" id="email" :value="old('email', $institution->email)" /></x-field>
            <div class="sm:col-span-2"><x-field label="Address" name="address" :error="$errors->first('address')"><x-form.input name="address" id="address" :value="old('address', $institution->address)" /></x-field></div>
            <x-location-fields :record="$institution" />
        </div>
        @include('insurer._buttons', ['modal' => 'editInstitution', 'label' => 'Save'])
    </form>
</x-modal>

<x-modal id="mailServer" icon="ph-plugs-connected" title="Mail server" :subtitle="'Of '.$institution->name" size="lg">
    <form method="POST" action="{{ route('saas.institutions.mail', $institution) }}" class="space-y-6">@csrf
        <fieldset><legend class="font-semibold text-sm mb-3">Sending (SMTP)</legend><div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Server" name="smtp_host" required :error="$errors->first('smtp_host')"><x-form.input name="smtp_host" id="smtp_host" :value="$now('smtp_host')" placeholder="mail.office.co.tz" required /></x-field>
            <x-field label="Port" name="smtp_port" hint="587, or 465" :error="$errors->first('smtp_port')"><x-form.input name="smtp_port" id="smtp_port" inputmode="numeric" :value="$now('smtp_port', '587')" /></x-field>
            <x-field label="Username" name="smtp_username"><x-form.input name="smtp_username" id="smtp_username" autocomplete="off" :value="$now('smtp_username', $asked['address'] ?? '')" /></x-field>
            <x-field label="Password" name="smtp_password"><x-form.input type="password" name="smtp_password" id="smtp_password" autocomplete="new-password" :placeholder="in_array('smtp_password', $kept, true) ? 'Saved, leave blank to keep' : ''" /></x-field>
            <x-field label="Sent from (address)" name="smtp_from_address" hint="Empty uses the username" :error="$errors->first('smtp_from_address')"><x-form.input type="email" name="smtp_from_address" id="smtp_from_address" :value="$now('smtp_from_address')" /></x-field>
            <x-field label="Sent from (name)" name="smtp_from_name"><x-form.input name="smtp_from_name" id="smtp_from_name" :value="$now('smtp_from_name')" /></x-field></div></fieldset>
        <fieldset><legend class="font-semibold text-sm mb-3">Incoming (IMAP), for answers of their clients</legend><div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Server" name="imap_host" :error="$errors->first('imap_host')"><x-form.input name="imap_host" id="imap_host" :value="$now('imap_host')" /></x-field>
            <div class="grid grid-cols-2 gap-4"><x-field label="Port" name="imap_port" :error="$errors->first('imap_port')"><x-form.input name="imap_port" id="imap_port" inputmode="numeric" :value="$now('imap_port', '993')" /></x-field>
                <x-field label="Encryption" name="imap_security"><x-form.select name="imap_security" id="imap_security">@foreach(['ssl' => 'SSL/TLS', 'starttls' => 'STARTTLS'] as $value => $text)<option value="{{ $value }}" @selected($now('imap_security', 'ssl') === $value)>{{ $text }}</option>@endforeach</x-form.select></x-field></div>
            <x-field label="Username" name="imap_username" hint="Empty uses the one for sending"><x-form.input name="imap_username" id="imap_username" autocomplete="off" :value="$now('imap_username')" /></x-field>
            <x-field label="Password" name="imap_password" hint="Empty uses the one for sending"><x-form.input type="password" name="imap_password" id="imap_password" autocomplete="new-password" :placeholder="in_array('imap_password', $kept, true) ? 'Saved, leave blank to keep' : ''" /></x-field></div></fieldset>
        @include('insurer._buttons', ['modal' => 'mailServer', 'label' => 'Save'])
    </form>
</x-modal>
@if($errors->hasAny(['name', 'code', 'phone', 'email', 'address']))<script>document.addEventListener('DOMContentLoaded', () => openModal('editInstitution'));</script>@elseif($errors->hasAny(['smtp_host', 'smtp_port', 'smtp_from_address', 'imap_host', 'imap_port']))<script>document.addEventListener('DOMContentLoaded', () => openModal('mailServer'));</script>@endif
@endsection
