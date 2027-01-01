@php
    // The app's own screens come from config/apps.php. On desktop the sidebar lists them, so these
    // tabs only show on small screens; the screens of one VICOBA group are tabs everywhere.
    $user = auth()->user();
    $group = $vicobaGroup ?? null;
    $memberId = isset($vicobaMember) ? $vicobaMember->id : null;

    if ($module === 'vicoba') {
        $memberId ??= $group?->vicobaMembers()->where('is_active', true)->value('id');
        $tabs = collect(config('apps.vicoba.menu'))->reject(fn ($item) => isset($item['action']) || ($group && ! isset($item['scope'])))
            ->map(fn ($item) => $item + ['params' => match ($item['scope'] ?? null) {
                'group' => $group ? ['group' => $group->id] : null,
                'member' => $memberId ? ['member' => $memberId] : null,
                default => [],
            }])->whereNotNull('params');
    } else {
        $tabs = collect(\App\Support\AppRegistry::entries(\App\Support\AppRegistry::forRoute($module.'.index'), $user))
            ->filter(fn ($item) => str_starts_with($item['route'], $module.'.'))
            ->map(fn ($item) => $item + ['params' => []]);
    }

    // The tab that names the screen most closely is the one that is lit, and only that one.
    $route = (string) Route::currentRouteName();
    $lit = $tabs->pluck('route')->filter(fn ($name) => $route === $name || str_starts_with($route, $name.'.'))->sortByDesc(fn ($name) => strlen($name))->first();
@endphp
@if($tabs->count() > 1)
<div class="module-tabs no-print {{ $module === 'vicoba' && $group ? '' : 'module-tabs-menu' }}">
    @foreach($tabs as $tab)
        <a href="{{ route($tab['route'], $tab['params']) }}" class="kade-chip {{ $tab['route'] === $lit ? 'active' : '' }}">{{ $tab['label'] }}</a>
    @endforeach
</div>
<script>(tabs => { const lit = tabs.querySelector('.active'); if (lit) { tabs.scrollLeft = lit.offsetLeft - (tabs.clientWidth - lit.offsetWidth) / 2; } })(document.currentScript.previousElementSibling);</script>
@endif
