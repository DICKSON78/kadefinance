@php
    $subscription = Auth::check() && ! Auth::user()->isSuperAdmin() ? $tenant?->currentSubscription : null;
    $day = fn ($date) => $date->format('d M Y');
    $renewsSoon = $subscription?->status === 'Active' && $subscription->end_date
        && $subscription->end_date->lte(today()->addDays(config('saas.invoice_days_before')));
@endphp

@if($subscription?->status === 'Trial')
    @php $daysLeft = $subscription->trial_ends_at ? (int) max(0, today()->diffInDays($subscription->trial_ends_at)) : 0; @endphp
    <div class="notice {{ $daysLeft <= 1 ? 'notice-warning' : 'notice-info' }} no-print">
        <span class="flex-1 min-w-[220px]">
            @if($subscription->isTrialExpired())
                <strong>Your free trial has ended.</strong> Choose a plan to continue; your data is safe.
            @elseif($daysLeft === 0)
                <strong>Last day of your free trial.</strong> Choose a plan to keep access tomorrow.
            @else
                <strong>{{ $daysLeft }} {{ Str::plural('day', $daysLeft) }} left in your free trial.</strong> It runs until {{ $day($subscription->trial_ends_at) }}.
            @endif
        </span>
        @can('billing.manage')
            <a href="{{ route('billing.index') }}" class="kade-btn kade-btn-primary kade-btn-sm">Choose a Plan</a>
        @endcan
    </div>
@elseif($renewsSoon)
    <div class="notice {{ $subscription->end_date->lt(today()) ? 'notice-danger' : 'notice-warning' }} no-print">
        <span class="flex-1 min-w-[220px]">
            @if($subscription->isLapsed())
                <strong>Your plan ended on {{ $day($subscription->end_date) }}.</strong> Pay the open invoice to open your apps again.
            @elseif($subscription->isInGrace())
                <strong>Your plan ended on {{ $day($subscription->end_date) }}.</strong> Access stops after {{ $day($subscription->end_date->copy()->addDays(config('saas.grace_days'))) }} if the invoice is not paid.
            @else
                <strong>Your plan renews on {{ $day($subscription->end_date) }}.</strong> The invoice is ready under Plan &amp; Billing.
            @endif
        </span>
        @can('billing.manage')
            <a href="{{ route('billing.index') }}" class="kade-btn kade-btn-primary kade-btn-sm">View invoice</a>
        @endcan
    </div>
@endif

@if($subscription && ! $tenant->onboarding_complete && Route::is('dashboard'))
    @can('compliance.manage')
        <div class="notice notice-info no-print">
            <span class="flex-1 min-w-[220px]"><strong>Finish setting up your institution.</strong> Add the licence number, institution type and TIN so your reports carry the right details.</span>
            <a href="{{ route('compliance.index') }}" class="kade-btn kade-btn-outline kade-btn-sm">Add details</a>
        </div>
    @endcan
@endif
