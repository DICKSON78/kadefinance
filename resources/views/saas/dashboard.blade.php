@extends('layouts.app')
@section('title', 'Platform - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
<x-dashboard title="Platform" subtitle="The institutions that joined, and what they pay">
    <x-slot:actions><a href="{{ route('saas.institutions', ['new' => 1]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New institution</a></x-slot:actions>
    <x-slot:figures>
        <x-stat-card icon="ph-bank" label="Institutions" :value="number_format($institutions)" :hint2="number_format($active).' can sign in'" :href="route('saas.institutions')" />
        <x-stat-card icon="ph-repeat" label="Every month" :value="Money::short($income)" :hint2="'From '.number_format($running).' paid '.Str::plural('plan', $running)" :href="route('saas.plans')" />
        <x-stat-card icon="ph-hourglass-medium" label="Trials ending" :value="number_format($trials->count())" hint2="In the next 30 days" />
        <x-stat-card icon="ph-receipt" label="Not paid yet" :value="Money::short($due)" :hint2="number_format($late).' of '.number_format($waiting).' past the due day'" :href="route('saas.payments', ['show' => 'waiting'])" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Paid to the platform" :total="Money::short($billed->sum())" :labels="$billed->keys()" :values="$billed" />
        <x-chart-card title="New institutions" :total="number_format($signups->sum())" type="line" color="#F69872" :money="false" :labels="$signups->keys()" :values="$signups" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Newest institutions</h2><a href="{{ route('saas.institutions') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-bank">Institution</th><th>Kind</th><th>Plan</th><th>Joined</th><th></th></tr></thead><tbody>
            @forelse($newest as $one)<tr><td class="font-medium">{{ $one->name }}</td><td>{{ \App\Models\InstitutionType::ABOUT[$one->mfi_tier][0] ?? '-' }}</td><td>@include('saas._plan', ['subscription' => $one->currentSubscription])</td><td>{{ $one->created_at?->format('d M Y') }}</td><td class="text-right"><a href="{{ route('saas.institutions.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
            @empty<tr><td colspan="5"><x-empty icon="ph-bank" title="No institution yet" subtitle="It shows here when one registers." /></td></tr>@endforelse</tbody></table></div>
    </section>

    <x-slot:rail>
        <x-rail-counts title="Trials ending soon" :rows="$trials->take(5)->map(fn ($one) => [$one->institution?->name, $one->trial_ends_at->format('d M'), route('saas.institutions.show', $one->institution_id)])">No trial ends in the next 30 days.</x-rail-counts>
        <x-rail-counts title="Kinds" :rows="$kinds->map(fn ($many, $name) => [$name, $many])->values()" />
        <x-rail-counts title="Where they are" :rows="$places->map(fn ($many, $name) => [$name, $many])->values()" />
        <x-rail-counts title="Plans in use" :rows="$plans->map(fn ($many, $name) => [$name, $many, route('saas.plans')])->values()">Nobody is on a paid plan yet.</x-rail-counts>
    </x-slot:rail>
</x-dashboard>
@endsection
