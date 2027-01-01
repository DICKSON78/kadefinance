@php
    $ended = (bool) $subscription?->isLapsed();
    [$tone, $state] = match (true) {
        ! $subscription => ['gray', 'None'],
        $ended => ['red', 'Ended'],
        $subscription->status === 'Trial' => ['blue', 'Trial'],
        default => ['green', $subscription->status],
    };
    $last = $subscription?->status === 'Trial' ? $subscription->trial_ends_at : $subscription?->end_date;
@endphp
<span class="font-medium">{{ $subscription?->plan?->name ?? 'No plan' }}</span> <span class="badge badge-{{ $tone }}">{{ $state }}</span>
@if($last)<small class="block text-xs text-gray-600 mt-0.5">{{ $ended ? 'on' : 'until' }} {{ $last->format('d M Y') }}</small>@endif
