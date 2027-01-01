@extends('layouts.app')
@section('title', 'Institutions - FedhaDesk')
@section('content')
<x-page-head title="Institutions" subtitle="Everybody who joined the platform"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newInstitution')"><i class="ph ph-plus"></i> New institution</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<section class="card"><x-list-tools :rows="$institutions" placeholder="Name, code, email or phone" />
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-bank">Institution</th><th>Kind</th><th>Contact</th><th>Plan</th><th>Users</th><th>Joined</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($institutions as $one)<tr><td class="font-medium">{{ $one->name }}<small class="block text-xs font-normal text-gray-600">{{ collect([$one->code, $one->region?->name])->filter()->implode(', ') }}</small></td>
            <td>{{ \App\Models\InstitutionType::ABOUT[$one->mfi_tier][0] ?? '-' }}</td><td>{{ $one->phone ?: '-' }}<small class="block text-xs text-gray-600">{{ $one->email }}</small></td>
            <td>@include('saas._plan', ['subscription' => $one->currentSubscription])</td><td class="tabular-nums">{{ number_format($one->users_count) }}</td><td class="whitespace-nowrap">{{ $one->created_at?->format('d M Y') }}</td>
            <td><span class="badge badge-{{ $one->is_active ? 'green' : 'gray' }}">{{ $one->is_active ? 'On' : 'Off' }}</span></td><td class="text-right"><a href="{{ route('saas.institutions.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Manage</a></td></tr>
        @empty<tr><td colspan="8"><x-empty icon="ph-bank" title="No institution found" subtitle="Try another name, or open a new one." /></td></tr>@endforelse</tbody></table></div>
    @if($institutions->hasPages())<div class="px-5 py-4">{{ $institutions->links() }}</div>@endif</section>

<x-modal id="newInstitution" icon="ph-bank" title="New institution" subtitle="It starts on the free trial, as when it registers by itself" size="lg">
    <form method="POST" action="{{ route('saas.institutions.store') }}" class="space-y-5">@csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2"><x-field label="Name of the institution" name="institution_name" required :error="$errors->first('institution_name')"><x-form.input name="institution_name" id="institution_name" :value="old('institution_name')" required /></x-field></div>
            <x-field label="Kind" name="institution_type" required :error="$errors->first('institution_type')"><x-form.select name="institution_type" id="institution_type" required><option value="">Choose</option>@foreach($kinds as $kind)<option value="{{ $kind }}" @selected(old('institution_type') === $kind)>{{ \App\Models\InstitutionType::ABOUT[$kind][0] ?? $kind }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Phone" name="institution_phone" :error="$errors->first('institution_phone')"><x-form.input type="tel" name="institution_phone" id="institution_phone" :value="old('institution_phone')" /></x-field>
            <div class="sm:col-span-2"><x-field label="Email" name="institution_email" :error="$errors->first('institution_email')"><x-form.input type="email" name="institution_email" id="institution_email" :value="old('institution_email')" /></x-field></div>
            <x-location-fields />
        </div>
        <fieldset class="border-t border-[#E1E5F0] pt-4"><legend class="sr-only">Director</legend><p class="font-semibold text-sm mb-3">The director, who signs in first</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Full name" name="name" required :error="$errors->first('name')"><x-form.input name="name" id="name" :value="old('name')" required /></x-field>
                <x-field label="Phone" name="phone" :error="$errors->first('phone')"><x-form.input type="tel" name="phone" id="phone" :value="old('phone')" /></x-field>
                <x-field label="Email" name="email" required :error="$errors->first('email')" hint="They sign in with it"><x-form.input type="email" name="email" id="email" :value="old('email')" autocomplete="off" required /></x-field>
                <x-field label="First password" name="password" required :error="$errors->first('password')" hint="At least 10 characters with a small letter, a capital letter and a number"><x-form.input name="password" id="password" autocomplete="off" required /></x-field>
            </div></fieldset>
        @include('insurer._buttons', ['modal' => 'newInstitution', 'label' => 'Open it'])
    </form>
</x-modal>
@if(request()->boolean('new') || $errors->any())<script>document.addEventListener('DOMContentLoaded', () => openModal('newInstitution'));</script>@endif
@endsection
