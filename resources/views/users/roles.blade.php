@extends('layouts.app')
@section('title', 'Roles - FedhaDesk')
@section('content')
<x-page-head title="Roles" subtitle="What each kind of staff may do" back="Users" :backUrl="route('users.index')"><x-slot:actions><a href="{{ route('users.roles.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New role</a></x-slot:actions></x-page-head>
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Your own roles</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Role</th><th class="text-right">May do</th><th class="text-right">Staff</th><th></th></tr></thead><tbody>
    @forelse($own as $role)<tr><td><p class="font-medium">{{ $role->name }} @unless($role->is_active)<span class="badge badge-gray">Off</span>@endunless</p>@if($role->description)<p class="text-sm text-gray-600">{{ $role->description }}</p>@endif</td><td class="text-right tabular-nums">{{ $role->permissions->count() }}</td><td class="text-right tabular-nums">{{ $role->users_count }}</td><td><div class="flex justify-end gap-2"><a href="{{ route('users.roles.edit', $role) }}" class="kade-btn kade-btn-outline kade-btn-xs">Edit</a>@if($role->users_count === 0)<form method="POST" action="{{ route('users.roles.destroy', $role) }}" data-confirm="Remove the role {{ $role->name }}?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn" aria-label="Remove"><i class="ph ph-trash"></i></button></form>@endif</div></td></tr>
    @empty<tr><td colspan="4"><x-empty icon="ph-users-three" title="No roles of your own" subtitle="Make one when no standard role fits, such as a branch manager." /></td></tr>@endforelse
</tbody></table></div></section>
<section class="card"><div class="card-header"><div><h2 class="font-semibold">Standard roles</h2><p class="text-sm text-gray-600">They cannot be changed. Copy one to start from it.</p></div></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Role</th><th class="text-right">Staff</th><th></th></tr></thead><tbody>
    @foreach($standard as $role)<tr><td class="font-medium">{{ $role->name }}</td><td class="text-right tabular-nums">{{ $role->users_count }}</td><td class="text-right"><a href="{{ route('users.roles.create', ['from' => $role->id]) }}" class="kade-btn kade-btn-outline kade-btn-xs">Copy</a></td></tr>@endforeach
</tbody></table></div></section>
@endsection
