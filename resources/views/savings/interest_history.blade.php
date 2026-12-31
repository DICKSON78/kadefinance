@extends('layouts.app')

@section('title', 'Interest Posting History - FedhaDesk')

@section('content')
<x-page-head icon="ph-clock-counter-clockwise" title="Interest Posting History" subtitle="All savings interest posting runs">
    <x-slot:actions>
        @can('savings.interest')
        <a href="{{ route('savings.post_interest') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-calculator"></i>
            <span>Post Interest</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-data-card :rows="$postings" title="Interest Postings" :count="$postings->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Product</th>
                <th>Period</th>
                <th class="text-right">Accounts</th>
                <th class="text-right">Total Interest</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($postings as $p)
            <tr>
                <td class="text-gray-500">{{ \Carbon\Carbon::parse($p->posting_date)->format('d M Y') }}</td>
                <td class="font-semibold" style="color:#4E5186;">{{ $p->product?->name ?? 'All Products' }}</td>
                <td class="text-gray-500">{{ \Carbon\Carbon::parse($p->period_start)->format('d M Y') }} to {{ \Carbon\Carbon::parse($p->period_end)->format('d M Y') }}</td>
                <td class="text-right tabular-nums">{{ number_format($p->total_accounts) }}</td>
                <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($p->total_interest) }}</td>
                <td>
                    @if($p->status === 'Posted')
                        <span class="badge badge-green">Posted</span>
                    @else
                        <span class="badge badge-{{ $p->status === 'Undone' ? 'gray' : 'amber' }}">{{ $p->status }}</span>@if($p->undo_reason)<span class="block text-xs text-gray-600 mt-1">{{ $p->undo_reason }}, {{ $p->undoneBy?->name }}</span>@endif
                    @endif
                </td>
                <td class="text-right">@if($newest->contains($p->id))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.getElementById('undoForm').action = '{{ route('savings.interest.undo', $p) }}'; openModal('undoModal')">Undo</button>@endif</td>
            </tr>
            @empty
            <tr>
                <td colspan="7">
                    <x-empty icon="ph-clock-counter-clockwise" title="No interest postings yet" subtitle="Interest postings will appear here once processed." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $postings->links() }}</div>
    </x-slot:footer>
</x-data-card>
<x-modal id="undoModal" icon="ph-arrow-counter-clockwise" title="Undo this interest" subtitle="It is taken back from every account that got it, with its tax"><form id="undoForm" method="POST" class="space-y-4">@csrf
    <x-field label="Reason" name="reason" required><x-form.input id="undo_reason" name="reason" minlength="5" maxlength="255" required placeholder="e.g. The rate was wrong" /></x-field>
    <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('undoModal')" class="kade-btn kade-btn-outline">Back</button><button type="submit" class="kade-btn kade-btn-danger">Undo the interest</button></div></form></x-modal>
@endsection
