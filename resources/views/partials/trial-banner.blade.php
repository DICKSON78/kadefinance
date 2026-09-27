@php
    $trialInst = Auth::check() ? Auth::user()->institution : null;
    $trialSub = $trialInst ? $trialInst->currentSubscription()->first() : null;
@endphp

@if($trialSub && $trialSub->status === 'Trial')
    @php
        $daysLeft = $trialSub->trial_ends_at
            ? now()->startOfDay()->diffInDays($trialSub->trial_ends_at->copy()->startOfDay())
            : 0;
        $expired = $trialSub->trial_ends_at && $trialSub->trial_ends_at->lt(now());
        $dayLabel = $daysLeft === 1 ? '1 day' : ($daysLeft . ' days');
    @endphp
    <div class="card mb-6 px-5 py-4" style="border-color:#e8b44c;background:linear-gradient(90deg,#1a0a0e 0%,#44000f 60%,#800020 100%);">
        <div class="flex flex-wrap items-center gap-4">
            <div class="h-11 w-11 rounded-full flex items-center justify-center shrink-0" style="background:rgba(232,180,76,.15);border:1px solid #e8b44c;">
                <i class="fas fa-gift" style="color:#e8b44c;"></i>
            </div>
            <div class="flex-1 min-w-[200px]">
                @if($expired)
                    <div class="text-sm font-semibold" style="color:#e8b44c;">Your free trial has ended</div>
                    <div class="text-sm" style="color:rgba(255,255,255,.85);">Choose a plan to continue using KADEFinance without interruption.</div>
                @elseif($daysLeft === 0)
                    <div class="text-sm font-semibold" style="color:#e8b44c;">Last day of your free trial</div>
                    <div class="text-sm" style="color:rgba(255,255,255,.85);">Your trial ends today ({{ $trialSub->trial_ends_at->format('d M Y') }}). Select a plan to keep access.</div>
                @else
                    <div class="text-sm font-semibold" style="color:#e8b44c;">Welcome! Enjoy KADEFinance free for {{ $dayLabel }}</div>
                    <div class="text-sm" style="color:rgba(255,255,255,.85);">Your {{ $trialInst->name }} trial runs until {{ $trialSub->trial_ends_at->format('d M Y') }} — no card required.</div>
                @endif
            </div>
            <a href="{{ route('billing.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold text-white transition-all duration-200 shadow-md hover:shadow-lg shrink-0"
               style="background:#e8b44c;color:#1a0a0e;" onmouseover="this.style.background='#d99a2b'" onmouseout="this.style.background='#e8b44c'">
                <i class="fas fa-rocket"></i> Choose a Plan
            </a>
        </div>
    </div>
@endif

@if($trialInst && ! $trialInst->onboarding_complete)
    <div class="card mb-6 px-5 py-4" style="border-color:#e8b44c;background:#fdf8ee;">
        <div class="flex flex-wrap items-center gap-4">
            <div class="h-11 w-11 rounded-full flex items-center justify-center shrink-0" style="background:rgba(232,180,76,.2);">
                <i class="fas fa-clipboard-list" style="color:#a8760a;"></i>
            </div>
            <div class="flex-1 min-w-[200px]">
                <div class="text-sm font-semibold" style="color:#44000f;">Finish setting up your account</div>
                <div class="text-sm" style="color:#6b7280;">Add your institution details, BOT licence and TIN to complete onboarding.</div>
            </div>
            <a href="{{ route('billing.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold shrink-0" style="border:1px solid #800020;color:#800020;" onmouseover="this.style.background='#800020';this.style.color='#fff'" onmouseout="this.style.background='transparent';this.style.color='#800020'">
                Continue Onboarding
            </a>
        </div>
    </div>
@endif