@extends('layouts.app')

@section('title', 'Groups - KADEFinance')

@section('content')
<x-page-head icon="fa-users" title="Groups" subtitle="Member groups and their members">
    <x-slot:actions>
        <a href="{{ route('clients.groups.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i>
            <span>New Group</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="fa-search" type="text" name="search" value="{{ request('search') }}" placeholder="Group name or number..." />
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="fas fa-search"></i> Filter
        </button>
        @if(request()->has('search'))
            <a href="{{ route('clients.groups') }}" class="kade-btn kade-btn-outline">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
</div>

<x-data-card title="Groups" :count="method_exists($groups, 'total') ? $groups->total() : count($groups ?? [])">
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
                        <x-avatar :name="$group->name" tone="gold" />
                        <div>
                            <strong>{{ $group->name }}</strong>
                            <small>{{ $group->code ?? '—' }} · {{ Str::limit($group->description ?? 'No description', 40) }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $group->center?->name ?? '—' }}</td>
                <td>{{ $group->branch?->name ?? '—' }}</td>
                <td class="text-center font-semibold" style="color:#800020;">{{ $group->members_count ?? 0 }}</td>
                <td>
                    <span class="badge {{ $group->is_active ? 'badge-green' : 'badge-gray' }}">
                        {{ $group->is_active ? 'Active' : 'Inactive' }}
                    </span>
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('clients.groups.show', $group) }}"
                           class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('clients.groups.edit', $group) }}"
                           class="kade-icon-btn kade-icon-btn-blue" title="Edit">
                            <i class="fas fa-pen"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6">
                    <x-empty icon="fa-users" title="No groups yet" subtitle="Click 'New Group' to create one." />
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