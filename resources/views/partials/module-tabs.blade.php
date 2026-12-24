@php
    // The app's own screens come from config/apps.php. On desktop the sidebar lists them, so these
    // tabs only show on small screens; a VICOBA group's screens are tabs everywhere.
    $user = auth()->user();
    $group = $vicobaGroup ?? null;
    $memberId = isset($vicobaMember) ? $vicobaMember->id : null;

    if ($module === 'vicoba') {
        $memberId ??= $group?->vicobaMembers()->where('is_active', true)->value('id');
        $tabs = collect(config('apps.vicoba.menu'))->reject(fn ($item) => isset($item['action']) || ($group && $item['route'] === 'vicoba.council.index'))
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

    $route = (string) Route::currentRouteName();
@endphp
@if($tabs->count() > 1)
<div class="module-tabs no-print {{ $module === 'vicoba' && $group ? '' : 'module-tabs-menu' }}">
    @foreach($tabs as $tab)
        <a href="{{ route($tab['route'], $tab['params']) }}" class="kade-chip {{ $route === $tab['route'] || str_starts_with($route, $tab['route'].'.') ? 'active' : '' }}">{{ $tab['label'] }}</a>
    @endforeach
</div>
@endif
