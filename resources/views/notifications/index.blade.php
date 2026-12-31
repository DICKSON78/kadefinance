@extends('layouts.app')

@section('title', 'Notification Log')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Notification Log</h1>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('notifications.index') }}" class="flex flex-col md:flex-row gap-3 mb-4">
                <x-form.input type="text" name="q" value="{{ request('q') }}" placeholder="Search recipient or subject..."
                       class="flex-1"/>
                <x-form.select name="channel">
                    <option value="">All channels</option>
                    <option value="sms" {{ request('channel') === 'sms' ? 'selected' : '' }}>SMS</option>
                    <option value="email" {{ request('channel') === 'email' ? 'selected' : '' }}>Email</option>
                </x-form.select>
                <x-form.select name="delivery" aria-label="What became of it">
                    <option value="">Arrived or not</option>
                    @foreach(['Delivered' => 'Reached the phone', 'Waiting' => 'On its way', 'Lost' => 'Did not arrive'] as $value => $text)<option value="{{ $value }}" @selected(request('delivery') === $value)>{{ $text }}</option>@endforeach
                </x-form.select>
                <button type="submit" class="kade-btn kade-btn-primary whitespace-nowrap">
                    <i class="ph ph-funnel mr-2"></i>Filter
                </button>
            </form>

            <div class="table-responsive">
                <x-list-tools :rows="$logs" />
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Recipient</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Sent At</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td>
                                    <span class="px-2 py-1 rounded text-xs font-semibold {{ $log->channel === 'sms' ? 'bg-blue-100 text-blue-800' : 'bg-purple-100 text-purple-800' }}">
                                        <i class="ph {{ $log->channel === 'sms' ? 'ph-chat-text' : 'ph-envelope-simple' }} mr-1"></i>{{ strtoupper($log->channel) }}
                                    </span>
                                </td>
                                <td class="font-medium">{{ $log->recipient }}</td>
                                <td>
                                    <span class="text-sm text-gray-800">{{ $log->subject }}</span>
                                    <p class="text-xs text-gray-500 truncate max-w-xs">{{ $log->content }}</p>
                                </td>
                                <td>
                                    <span class="px-2 py-1 rounded text-xs font-semibold {{ $log->status === 'Failed' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">
                                        {{ $log->status }}
                                    </span>
                                    @if($log->delivery)<span class="badge badge-{{ ['Waiting' => 'amber', 'Delivered' => 'green', 'Lost' => 'red'][$log->delivery] }}">{{ ['Waiting' => 'On its way', 'Delivered' => 'Reached the phone', 'Lost' => 'Did not arrive'][$log->delivery] }}</span>@endif
                                    @if($log->delivery_note || $log->error)<p class="text-xs text-gray-600 max-w-xs">{{ $log->delivery_note ?: $log->error }}</p>@endif
                                </td>
                                <td class="text-sm text-gray-600">{{ $log->sent_at?->format('d M Y H:i') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-8 text-gray-500">
                                    No notifications have been sent yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $logs->links() }}
            </div>
        </div>
    </div>
</div>
@endsection