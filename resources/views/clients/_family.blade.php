@php $mayEdit = auth()->user()->can('clients.manage'); @endphp
<x-section icon="ph-users-four" title="Family" :subtitle="$client->family->where('is_dependent', true)->count().' depend on the client'">
    @if($mayEdit)<x-slot:actions><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('addFamily')"><i class="ph ph-plus"></i> Add</button></x-slot:actions> @endif
    @php $shared = (float) $client->family->sum('heir_share'); @endphp
    @if($shared > 0 && round($shared, 2) !== 100.0)<p class="text-sm text-red-700 mb-2">The heirs come to {{ $shared }}%. Together they must come to 100%.</p>@endif
    <ul class="divide-y divide-[#EDF0F9]">@forelse($client->family as $member)
        <li class="py-3 text-sm flex flex-wrap items-center justify-between gap-3">
            <span class="min-w-0"><strong>{{ $member->full_name }}</strong> @if($member->is_dependent)<span class="badge badge-amber">Dependent</span>@endif @if($member->heir_share > 0)<span class="badge badge-blue">Heir, {{ $member->heir_share }}%</span>@endif
                <span class="block text-gray-600">{{ implode(', ', array_filter([$member->relationship, $member->date_of_birth ? $member->date_of_birth->age.' years' : null, $member->occupation, $member->phone])) }}</span>
                @if($member->asClient)<a href="{{ route('clients.show', $member->asClient) }}" class="text-[#4E5186] hover:underline">Also a client, {{ $member->asClient->client_no }}</a>@endif</span>
            @if($mayEdit)<span class="flex gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('family{{ $member->id }}')">Edit</button>
                <form method="POST" action="{{ route('clients.family.destroy', $member) }}" data-confirm="Remove {{ $member->full_name }}?">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form></span>@endif
        </li>
    @empty<li class="py-3 text-sm text-gray-600">Nobody was written down yet.</li>@endforelse</ul>
</x-section>
