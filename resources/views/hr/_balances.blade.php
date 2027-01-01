<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach($balances as $type => $balance)
        @continue(str_contains($type, ',') && $balance['used'] === 0)
        <div class="card p-4">
            <p class="text-sm text-gray-600">{{ $type }}</p>
            <p class="text-xl font-semibold tabular-nums mt-1">{{ $balance['left'] }} <span class="text-sm font-normal text-gray-600">of {{ $balance['days'] }} days left</span></p>
            <div class="progress mt-2"><div class="progress-fill" style="width:{{ min(100, round($balance['left'] / $balance['days'] * 100)) }}%;background:#6E72A8"></div></div>
            <p class="text-xs text-gray-600 mt-2">@if(($balance['carried'] ?? 0) > 0){{ $balance['carried'] }} of them from last year, take them by {{ $balance['until']->format('d M Y') }}@else Until {{ $balance['ends']->format('d M Y') }}@endif</p>
        </div>
    @endforeach
</div>
