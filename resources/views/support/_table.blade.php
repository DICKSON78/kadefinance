{{-- Requests, for the institution and for the platform ($isPlatform). --}}
<div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-lifebuoy">Request</th>@if($isPlatform)<th>Institution</th>@endif<th>Asked by</th><th>About</th><th>Last word</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($requests as $one)<tr>
        <td class="font-medium">{{ $one->subject }}<small class="block text-xs font-normal text-gray-600">{{ $one->number }}</small></td>
        @if($isPlatform)<td>{{ $one->institution->name }}<small class="block text-xs text-gray-600">{{ $one->institution->phone }}</small></td>@endif
        <td><x-person :of="$one->author" /></td>
        <td>{{ \App\Models\SupportRequest::KINDS[$one->kind][1] ?? '-' }}</td>
        <td class="whitespace-nowrap">{{ $one->updated_at->locale('en')->diffForHumans() }}</td>
        <td><span class="badge badge-{{ $one->tone() }}">{{ $one->status === 'Waiting' && ! $isPlatform ? 'With FedhaDesk' : $one->status }}</span></td>
        <td class="text-right"><a href="{{ route($isPlatform ? 'saas.support.show' : 'support.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-lifebuoy" :title="$isPlatform ? 'Nobody waits here' : 'Nothing asked yet'" :subtitle="$isPlatform ? 'What institutions ask comes to this page.' : 'If something does not work, write to us with the button above.'" /></td></tr>@endforelse</tbody></table></div>
@if($requests->hasPages())<div class="px-5 py-4">{{ $requests->links() }}</div>@endif
