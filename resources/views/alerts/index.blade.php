@extends('layouts.app')

@section('title', 'Notifications - FedhaDesk')

@section('content')
<x-page-head title="Notifications" subtitle="What needs you, newest first. A job stays here until it is done">
    <x-slot:actions>
        @if($unread)
            <form method="POST" action="{{ route('alerts.read') }}">
                @csrf
                <button type="submit" class="kade-btn kade-btn-outline">Mark all as read</button>
            </form>
        @endif
    </x-slot:actions>
</x-page-head>

<section class="card overflow-hidden">
    <ul class="divide-y divide-[#E9EBF4]">
        @foreach($waiting as $item)
            <li>
                <a href="{{ $item['url'] }}" @class(['alert-row unread', 'is-late' => $item['late'] ?? false])>
                    <i class="ph {{ $item['icon'] }}"></i>
                    <span class="flex-1 min-w-0"><b>{{ $item['title'] }}</b><span>{{ $item['body'] }}</span></span>
                    <i class="ph ph-caret-right"></i>
                </a>
            </li>
        @endforeach
        @forelse($alerts as $alert)
            <li>
                <a href="{{ route('alerts.open', $alert->id) }}" class="alert-row {{ $alert->read_at ? '' : 'unread' }}">
                    <i class="ph {{ $alert->data['icon'] }}"></i>
                    <span class="flex-1 min-w-0"><b>{{ $alert->data['title'] }}</b><span>{{ $alert->data['body'] }}</span></span>
                    <time datetime="{{ $alert->created_at->toIso8601String() }}">{{ $alert->created_at->locale('en')->diffForHumans() }}</time>
                </a>
            </li>
        @empty
            <li @class(['py-12 text-center text-sm text-gray-500', 'hidden' => $waiting])>Nothing yet. New applications, approvals and payments will show here.</li>
        @endforelse
    </ul>
    @if($alerts->hasPages())
        <div class="px-5 py-3">{{ $alerts->links() }}</div>
    @endif
</section>
@endsection
