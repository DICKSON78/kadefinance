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
                        <span class="badge badge-amber">{{ $p->status }}</span>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6">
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
@endsection