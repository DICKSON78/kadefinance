{{-- $policies with customer, product and intermediary; $money shows what is owed. --}}
<x-list-tools :rows="$policies" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
    <table class="kade-table">
        <thead><tr><th>Number</th><th>Customer</th><th>Cover</th><th class="text-right">Sum insured</th><th class="text-right">Premium</th>@if($money)<th class="text-right">Owed</th>@endif<th>Status</th><th></th></tr></thead>
        <tbody>
            @forelse($policies as $policy)
                <tr>
                    <td><a href="{{ route('ins.policies.show', $policy) }}" class="font-medium hover:underline">{{ $policy->number() }}</a><span class="block text-xs text-gray-600">{{ $policy->intermediary?->name ?? 'Direct' }}</span></td>
                    <td>{{ $policy->customer->name }}<span class="block text-xs text-gray-600">{{ $policy->product->name }}</span></td>
                    <td>{{ $policy->starts_on->format('d M Y') }}<span class="block text-xs text-gray-600">to {{ $policy->ends_on->format('d M Y') }}</span></td>
                    <td class="text-right tabular-nums">{{ number_format($policy->sum_insured) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($policy->premium) }}</td>
                    @if($money)<td class="text-right tabular-nums {{ $policy->balance() > 0 ? 'font-semibold' : '' }}">{{ number_format($policy->balance()) }}</td>@endif
                    <td><span class="badge badge-{{ $policy->tone() }}">{{ $policy->stage() }}</span></td>
                    <td class="text-right"><a href="{{ route('ins.policies.show', $policy) }}" class="kade-btn kade-btn-outline kade-btn-xs">View</a></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="ph-shield" title="Nothing here" /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($policies->hasPages())<div class="p-4">{{ $policies->links() }}</div>@endif
