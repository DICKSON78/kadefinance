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
            <td><span class="badge badge-{{ $one->is_active ? 'green' : 'gray' }}">{{ $one->is_active ? 'On' : 'Off' }}</span></td><td><div class="flex justify-end gap-2"><form method="POST" action="{{ route('saas.institutions.enter', $one) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Open</button></form><a href="{{ route('saas.institutions.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Manage</a></div></td></tr>
        @empty<tr><td colspan="8"><x-empty icon="ph-bank" title="No institution found" subtitle="Try another name, or open a new one." /></td></tr>@endforelse</tbody></table></div>
    @if($institutions->hasPages())<div class="px-5 py-4">{{ $institutions->links() }}</div>@endif</section>

<x-modal id="newInstitution" icon="ph-bank" title="New institution" subtitle="It starts on the free trial, as when it registers by itself" size="lg">
    @include('auth._registration', ['forThem' => true])
</x-modal>
@if(request()->boolean('new') || $errors->any())<script>document.addEventListener('DOMContentLoaded', () => openModal('newInstitution'));</script>@endif
@endsection
