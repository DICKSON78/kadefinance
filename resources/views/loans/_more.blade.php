{{-- Rarer work on a loan. --}}
@php
    $me = auth()->user();
    $isLate = $isOpen && $loan->schedules->contains(fn ($row) => $row->balance > 0 && $row->due_date?->lt(today()));
    $more = array_filter([
        $isOpen && $loan->schedules->isNotEmpty() && $me->can('loans.writeoff') ? ['waiveModal', 'ph-hand-heart', 'Waive an amount'] : null,
        $maySkip && ($me->can('loans.follow_up') || $me->can('loans.restructure')) ? ['askSkip', 'ph-skip-forward', 'Skip an installment'] : null,
        $isLate && $me->can('loans.restructure') ? ['respreadModal', 'ph-calendar-plus', 'New dates for late amounts'] : null,
        $isOpen && ! $loan->frozen_on && $me->can('loans.restructure') ? ['freezeModal', 'ph-snowflake', 'Freeze'] : null,
        $isOpen && $me->can('loans.repay') ? ['chequesModal', 'ph-article', 'Take cheques'] : null,
        $isOpen && $ownSavings->isNotEmpty() && $me->can('savings.transact') && $loan->standingOrders->whereNull('stopped_at')->isEmpty() ? ['orderModal', 'ph-repeat', 'Pay from savings by itself'] : null,
        $mayUseDeposit > 0 && $me->can('loans.repay') ? ['depositModal', 'ph-vault', 'Use the deposit'] : null,
        $isOpen && $loan->schedules->isNotEmpty() && $me->can('loans.reverse') ? ['correctModal', 'ph-plus-minus', 'Add missing principal'] : null,
        $isOpen && $loan->repayments->whereNull('reversed_at')->isEmpty() && $me->can('loans.reverse') ? ['undoPayoutModal', 'ph-arrow-counter-clockwise', 'Take the payout back'] : null,
        in_array($loan->status, ['Pending', 'Approved'], true) && $me->can('loans.approve') ? ['partsModal', 'ph-stack', 'Pay out in parts'] : null,
        $loan->status === 'Written_Off' && $me->can('loans.writeoff') ? ['undoWriteOffModal', 'ph-arrow-counter-clockwise', 'Take the write-off back'] : null,
    ]);
@endphp
@if($more)
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" class="kade-btn kade-btn-outline" @click="open = ! open" :aria-expanded="open">More <i class="ph ph-caret-down"></i></button>
    <div class="user-dropdown w-64! max-sm:right-auto! max-sm:left-0!" x-show="open" x-cloak>
        @foreach($more as [$modal, $icon, $label])<button type="button" class="user-dropdown-item" @click="open = false; openModal('{{ $modal }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>@endforeach
    </div>
</div>
@endif
