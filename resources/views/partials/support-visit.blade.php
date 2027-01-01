{{-- Stands where the account menu is while the platform owner looks inside an institution. --}}
@php $seenAs = auth()->user()->roles->first(); @endphp
<div class="relative" x-data="{ open: false }" @keydown.escape="open = false">
    <button type="button" class="header-user visit" @click="open = !open" :aria-expanded="open" aria-label="Looking inside {{ $tenant?->name }} as {{ $seenAs?->name }}">
        <span class="header-user-avatar"><i class="ph-fill ph-lifebuoy"></i></span>
        <span class="visit-name">{{ $tenant?->name }}<small>as {{ $seenAs?->name }}</small></span>
        <i class="ph ph-caret-down text-[10px]"></i>
    </button>
    <div class="user-dropdown visit-menu" x-show="open" @click.outside="open = false" x-cloak>
        <p><b>{{ $tenant?->name }}</b>Nothing you do here is saved.</p>
        <h3>See it as</h3>
        <form method="POST" action="{{ route('support.look') }}">@csrf
            @foreach($visitRoles as $role)
                <button type="submit" name="role" value="{{ $role->id }}" class="user-dropdown-item" @if($role->is($seenAs)) aria-current="true" @endif><span>{{ $role->name }}</span>@if($role->is($seenAs))<i class="ph ph-check"></i>@endif</button>
            @endforeach
        </form>
    </div>
</div>
<form method="POST" action="{{ route('support.leave') }}">@csrf<button type="submit" class="visit-leave" aria-label="Leave {{ $tenant?->name }}"><i class="ph ph-sign-out"></i><span>Leave</span></button></form>
