{{-- Support in the header: what FedhaDesk answered, or for the platform what institutions asked. Filled by the same round trip as the bell. --}}
@php $isPlatform = ! $tenant; @endphp
<div class="relative" x-data="{ open: false, badge: 0, rows: [] }" @support-feed.window="badge = $event.detail.badge; rows = $event.detail.rows" @keydown.escape="open = false" :class="badge ? 'has-news' : 'max-md:hidden'">
    <button type="button" class="header-link" title="Support" @click="open = !open" :aria-label="badge ? 'Support, ' + badge + ' new' : 'Support'" :aria-expanded="open">
        <span class="header-icon-btn header-icon-help relative"><i class="ph ph-lifebuoy"></i><span class="alert-count" x-show="badge" x-text="badge > 99 ? '99+' : badge" x-cloak></span></span>
    </button>
    <div class="alert-panel" x-show="open" @click.outside="open = false" x-cloak>
        <div class="flex items-center justify-between gap-2 px-4 py-3"><h2 class="font-semibold">Support</h2>@unless($isPlatform)<a href="{{ route('support.index', ['new' => 1]) }}" class="text-sm font-medium text-[#4E5186] hover:underline">Ask for help</a>@endunless</div>
        <div class="alert-list max-h-96 overflow-y-auto divide-y divide-[#E9EBF4] border-y border-[#E9EBF4]">
            <template x-for="row in rows" :key="row.url"><a :href="row.url" class="alert-row" :class="{ unread: row.isNew }">
                <i class="ph" :class="row.icon"></i><span class="flex-1 min-w-0"><b x-text="row.title"></b><span class="line-clamp-3"><span class="inline! font-medium text-gray-800" x-text="row.who + ': '"></span><span class="inline!" x-text="row.words"></span></span></span><time x-text="row.time"></time>
            </a></template>
            <p class="px-4 py-8 text-center text-sm text-gray-500" x-show="! rows.length">{{ $isPlatform ? 'No institution has asked yet.' : 'Nothing asked yet. The answers come here.' }}</p>
        </div>
        <a href="{{ route($isPlatform ? 'saas.support' : 'support.index') }}" class="block px-4 py-3 text-center text-sm font-medium text-[#4E5186] hover:underline">{{ $isPlatform ? 'See all requests' : 'See all you asked' }}</a>
    </div>
</div>
