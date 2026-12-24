@props(['title', 'rows'])
{{-- Rows of [label, count, url or null]. --}}
<section class="card p-4">
    <h2 class="font-semibold mb-3">{{ $title }}</h2>
    <div class="space-y-2">
        @forelse($rows as $row)
            <div class="flex gap-2">
                <span class="soft-row justify-center min-w-11 !px-2 shrink-0 whitespace-nowrap">{{ $row[1] }}</span>
                @if($row[2] ?? null)
                    <a href="{{ $row[2] }}" class="soft-row flex-1 min-w-0"><span class="min-w-0 break-words">{{ $row[0] }}</span> <i class="ph ph-caret-right text-xs text-gray-400"></i></a>
                @else
                    <span class="soft-row flex-1 min-w-0"><span class="min-w-0 break-words">{{ $row[0] }}</span></span>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">{{ $slot->isEmpty() ? 'Nothing yet.' : $slot }}</p>
        @endforelse
    </div>
</section>
