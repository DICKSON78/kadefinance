@extends('layouts.app')

@section('title', 'Users')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">{{ auth()->user()->isSuperAdmin() ? 'Platform Team' : 'Users' }}</h1>
        <a href="{{ route('users.create') }}" class="kade-btn kade-btn-primary">
            Add User
        </a>
    </div>

<x-stat-cards :cards="$cards" />

    <div class="card">
        <x-list-tools :rows="$users" />
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th data-mark="person">Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Branch</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td class="font-medium">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @foreach($user->roles as $role)
                                    <span class="cell-pill role-pill"><i class="ph-fill ph-user-circle"></i>{{ $role->name }}</span>
                                @endforeach
                            </td>
                            <td>{{ $user->branch->name ?? '-' }}</td>
                            <td>
                                @if($user->is_active)
                                    <span class="badge bg-green-100 text-green-800">Active</span>
                                @else
                                    <span class="badge bg-red-100 text-red-800">Inactive</span>
                                @endif
                            </td>
                            <td>{{ $user->created_at->format('d/m/Y') }}</td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('users.edit', $user) }}" class="kade-icon-btn kade-icon-btn-brand" title="Edit" aria-label="Edit {{ $user->name }}"><i class="ph ph-pencil-simple"></i></a>
                                    <form action="{{ route('users.destroy', $user) }}" method="POST" data-confirm="Are you sure you want to delete this user?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete" aria-label="Delete {{ $user->name }}"><i class="ph ph-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-gray-500 py-8">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="card-body border-t border-gray-200">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
@endsection