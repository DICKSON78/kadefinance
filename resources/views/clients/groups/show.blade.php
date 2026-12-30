@extends('layouts.app')

@section('title', 'Group - ' . $group->name)

@section('content')
<x-page-head icon="ph-users-three" title="{{ $group->name }}" subtitle="{{ $group->code }} · Members: {{ $group->members->count() }}">
    <x-slot:actions>
        @can('clients.manage')
        <a href="{{ route('clients.groups.edit', $group) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-pencil-simple"></i>
            <span>Edit</span>
        </a>
        @endcan
        <x-record-actions kind="group" :record="$group" labels />
        @can('loans.apply')
        <a href="{{ route('loans.create', ['group_id' => $group->id]) }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-money-wavy"></i>
            <span>Issue Group Loan</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<div class="hero-card mb-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar">{{ strtoupper(mb_substr($group->name, 0, 2)) }}</div>
        <div class="flex-1">
            <p class="hero-subtitle mb-1">MEMBER GROUP</p>
            <h2 class="hero-title">{{ $group->name }}</h2>
            <div class="hero-meta">
                <span><i class="ph ph-hash"></i> {{ $group->code ?? '—' }}</span>
                <span><i class="ph ph-users"></i> {{ $group->members->count() }} members</span>
                <span><i class="ph ph-buildings"></i> {{ $group->center?->name ?? $group->branch?->name ?? '—' }}</span>
            </div>
        </div>
        <div class="hero-actions flex items-center gap-2">
            <span class="badge {{ $group->is_active ? 'badge-green' : 'badge-gray' }}">
                {{ $group->is_active ? 'Active' : 'Inactive' }}
            </span>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-users" tone="brand" label="Members" value="{{ $group->members->count() }}" :hint2="$group->members->where('gender', 'Female')->count().' women, '.$group->members->where('gender', 'Male')->count().' men'" />
    <x-stat-card icon="ph-money-wavy" tone="gold" label="Group Loans" value="{{ $group->loans->count() }}" :hint2="$group->loans->whereIn('status', ['Disbursed', 'Active'])->count().' running now'" />
    <x-stat-card icon="ph-hand-coins" label="Still owed" :value="\App\Support\Money::short($group->loans->whereIn('status', ['Disbursed', 'Active'])->sum('outstanding_balance'))" hint2="On loans that are running" />
    <x-stat-card icon="ph-buildings" tone="blue" label="Center" value="{{ $group->center?->name ?? '—' }}" hint2="Where the group meets" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Members -->
    <x-data-card title="Members" :count="$group->members->count()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Phone</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($group->members as $member)
                <tr>
                    <td>
                        <div class="cell-client">
                            <x-avatar :name="$member->full_name" />
                            <div>
                                <strong>{{ $member->full_name }}</strong>
                                <small>{{ $member->client_no ?? '' }}</small>
                            </div>
                        </div>
                    </td>
                    <td class="text-gray-500">{{ $member->phone }}</td>
                    <td class="text-right">
                        @can('clients.manage')
                        <form action="{{ route('clients.groups.members.remove', [$group, $member]) }}" method="POST"
                              data-confirm="Remove this member?" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Remove">
                                <i class="ph ph-user-minus"></i>
                            </button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="3">
                        <x-empty icon="ph-users" title="No members" subtitle="Members will appear here once added." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>

    <div class="space-y-6">
        <!-- Add member -->
        <x-section icon="ph-user-plus" title="Add Member" subtitle="Attach a client to this group">
            @can('clients.manage')
            <form action="{{ route('clients.groups.members.add', $group) }}" method="POST" class="flex gap-2">
                @csrf
                <x-form.select name="client_id" class="flex-1" required>
                    <option value="">Select client...</option>
                    @foreach($availableClients as $client)
                        <option value="{{ $client->id }}">{{ $client->full_name }} ({{ $client->client_no }})</option>
                    @endforeach
                </x-form.select>
                <button type="submit" class="kade-btn kade-btn-primary">
                    <i class="ph ph-plus"></i>
                </button>
            </form>
            @endcan
            @if($availableClients->isEmpty())
                <p class="text-sm text-gray-400 mt-3"><i class="ph ph-info"></i> All clients have already been included in this group.</p>
            @endif
        </x-section>

        <!-- Group loans -->
        <x-section icon="ph-money-wavy" title="Group Loans" subtitle="Loans issued to this group">
            <div class="space-y-2">
                @forelse($group->loans as $loan)
                <a href="{{ route('loans.show', $loan) }}" class="flex justify-between items-center p-3 rounded-lg bg-gray-50 hover:bg-[#fff5f6] transition-colors">
                    <div>
                        <p class="text-sm font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</p>
                        <p class="text-xs text-gray-400">{{ $loan->product?->name }}</p>
                    </div>
                    <span class="text-sm font-bold text-gray-900">TZS {{ number_format($loan->applied_amount) }}</span>
                </a>
                @empty
                <p class="text-sm text-gray-400">No group loans yet.</p>
                @endforelse
            </div>
        </x-section>
    </div>
</div>
<div class="mt-6"><x-extra-forms kind="group" :record="$group" /></div>
@endsection
