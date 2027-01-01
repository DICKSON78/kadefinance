{{-- The box at the top: it answers while you type, and Enter opens the full list. --}}
@php
    $isPlatform = (bool) auth()->user()?->isSuperAdmin();
    $clientsApp = $tenant && isset($apps[$tenant->isInsurer() ? 'insurer' : 'mfi']);
    [$searchUrl, $searchHint] = match (true) {
        $isPlatform => [route('saas.institutions'), 'Search institutions'],
        ! $clientsApp => [null, 'Search pages'],
        $tenant->isInsurer() => [route('ins.policies.index'), 'Search policies, customers, pages'],
        default => [route('clients.index'), 'Search clients, loans, pages'],
    };
    $searched = $searchUrl && url()->current() === $searchUrl && is_string(request()->query('search')) ? request()->query('search') : '';
@endphp
<div class="header-search" id="headerSearch" x-data="siteSearch(@js(route('find')), @js($searched))" @click.outside="close()" @keydown.escape="close(true)">
    <form method="GET" action="{{ $searchUrl ?? route('home') }}" role="search" @submit="go($event, @js($searchUrl !== null))">
        @if($tenant?->isInsurer() && $clientsApp)<input type="hidden" name="status" value="all">@endif
        <input type="search" name="search" x-model="text" @input.debounce.250ms="look()" @focus="text.trim().length > 1 && look()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
            value="{{ $searched }}" placeholder="{{ $searchHint }}" aria-label="{{ $searchHint }}" autocomplete="off" maxlength="100" role="combobox" aria-controls="headerFound" :aria-expanded="open">
        <button type="submit" aria-label="Search"><i class="ph ph-magnifying-glass text-base"></i></button>
    </form>
    <div class="header-found" id="headerFound" x-show="open" x-cloak>
        <template x-for="group in found" :key="group.name">
            <div>
                <h3 x-text="group.name"></h3>
                <template x-for="item in group.items" :key="item.url">
                    <a :href="item.url" :class="{ on: item.at === on }"><i class="ph" :class="item.icon"></i><span><b x-text="item.title"></b><small x-text="item.note"></small></span></a>
                </template>
            </div>
        </template>
        <p x-show="!found.length" x-text="failed ? 'The search did not answer. Try again.' : 'Nothing found. Try other words.'"></p>
    </div>
</div>
