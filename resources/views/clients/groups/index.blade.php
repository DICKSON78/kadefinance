@extends('layouts.app')

@section('title', 'Groups - FedhaDesk')

@section('content')
<x-page-head icon="ph-users-three" title="Groups" subtitle="Member groups and their members">
    <x-slot:actions>
        @can('clients.manage')
        <a href="{{ route('clients.groups.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i>
            <span>New Group</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Group name or number..." />
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Filter
        </button>
        @if(request()->has('search'))
            <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Reset
            </a>
        @endif
    </form>
</div>

<x-data-card :rows="$groups" title="Groups" :count="method_exists($groups, 'total') ? $groups->total() : count($groups ?? [])">
    <table class="kade-table">
        <thead>
            <tr>
                <th>Group</th>
                <th>Center</th>
                <th>Branch</th>
                <th class="text-center">Members</th>
                <th>Status</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $group)
            <tr>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$group->name" />
                        <div>
                            <strong>{{ $group->name }}</strong>
                            <small>{{ $group->code ?? '—' }} · {{ Str::limit($group->description ?? 'No description', 40) }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $group->center?->name ?? '—' }}</td>
                <td>{{ $group->branch?->name ?? '—' }}</td>
                <td class="text-center font-semibold" style="color:#4E5186;">{{ $group->members_count ?? 0 }}</td>
                <td>
                    <span class="badge {{ $group->is_active ? 'badge-green' : 'badge-gray' }}">
                        {{ $group->is_active ? 'Active' : 'Inactive' }}
                    </span>
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('clients.groups.show', $group) }}"
                           class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                        @can('clients.manage')
                        <a href="{{ route('clients.groups.edit', $group) }}"
                           class="kade-icon-btn kade-icon-btn-blue" title="Edit">
                            <i class="ph ph-pencil-simple"></i>
                        </a>
                        @endcan
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6">
                    <x-empty icon="ph-users-three" title="No groups yet" subtitle="Click 'New Group' to create one." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    @if(method_exists($groups, 'links'))
        <x-slot:footer>
            <div class="px-6 py-4">{{ $groups->links() }}</div>
        </x-slot:footer>
    @endif
</x-data-card>
@endsection