@props(['rows', 'empty' => 'Nothing in this period.', 'color' => '#6E72A8'])
{{-- rows: label => amount. Each bar is that row's share of the total. --}}
@php $total = collect($rows)->sum(); @endphp
<div class="space-y-3">
    @forelse($rows as $label => $amount)
        @php $share = $total > 0 ? max(0, round($amount / $total * 100)) : 0; @endphp
        <div>
            <div class="flex justify-between gap-3 text-sm"><span class="min-w-0 break-words">{{ str_replace('_', ' ', $label) }}</span><span class="text-gray-600 whitespace-nowrap tabular-nums">{{ \App\Support\Money::short($amount) }} ({{ $share }}%)</span></div>
            <div class="progress mt-1.5"><div class="progress-fill" style="width:{{ $share }}%;background:{{ $color }}"></div></div>
        </div>
    @empty
        <p class="text-sm text-gray-500">{{ $empty }}</p>
    @endforelse
</div>
