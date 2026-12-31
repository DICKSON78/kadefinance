{{-- Beside the payments: parts still to be paid out, changes, cheques and standing orders. --}}
@if($loan->payouts->isNotEmpty())
<section class="card"><div class="card-header"><h2 class="font-semibold">Paid out in parts</h2></div>
    <ul class="divide-y divide-[#EDF0F9]">@php $nextPart = $isOpen ? $loan->payouts->firstWhere('paid_on', null) : null; @endphp @foreach($loan->payouts as $part)
        <li class="px-5 py-3 text-sm flex flex-wrap items-center justify-between gap-3"><span><strong class="tabular-nums">TZS {{ number_format($part->amount) }}</strong><span class="block text-gray-600">{{ $part->paid_on ? 'Paid out on '.$part->paid_on->format('d M Y') : 'Planned for '.$part->planned_on->format('d M Y') }}{{ $part->condition ? '. '.$part->condition : '' }}</span></span>
            @if($part->paid_on)<span class="badge badge-green">Paid out</span>@elseif($nextPart?->is($part) && auth()->user()->can('loans.disburse'))<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="document.querySelector('#payPartModal form').action = @js(route('loans.parts.pay', $part)); openModal('payPartModal')">Pay out</button>@else<span class="badge badge-gray">Waiting</span>@endif</li>
    @endforeach</ul></section>
@endif
@if($loan->sendings->isNotEmpty())
<section class="card"><div class="card-header"><h2 class="font-semibold">Where the money went</h2></div>
    <ul class="divide-y divide-[#EDF0F9]">@foreach($loan->sendings as $sending)
        <li class="px-5 py-3 text-sm flex flex-wrap items-start justify-between gap-3"><span class="min-w-0"><strong class="tabular-nums">TZS {{ number_format($sending->amount) }}</strong> <span>{{ $sending->place() }}</span><span class="block text-gray-600">{{ implode(', ', array_filter([$sending->sent_on->format('d M Y'), $sending->account_no, $sending->account_name])) }}</span><span class="block text-gray-600">{{ implode(', ', array_filter([$sending->coa ? 'From '.$sending->coa->name : null, $sending->reference ? 'reference '.$sending->reference : null])) }}</span>@if($sending->note)<span class="block text-[#C8432B]">{{ $sending->note }}</span>@endif</span>
            <span class="text-right">@include('loans._sending_status')</span></li>
    @endforeach</ul></section>
@endif
@if($loan->adjustments->isNotEmpty())
<section class="card"><div class="card-header"><h2 class="font-semibold">Changes to the loan</h2></div>
    <ul class="divide-y divide-[#EDF0F9]">@foreach($loan->adjustments->sortByDesc('id') as $change)
        <li class="px-5 py-3 text-sm flex flex-wrap items-center justify-between gap-3"><span><strong>{{ $change->describe() }}</strong><span class="block text-gray-600">{{ $change->happened_on->format('d M Y') }}. {{ $change->reason }}</span></span>
            @if($change->cancelled_at)<span class="badge badge-gray">Taken back</span>@elseif(! in_array($change->kind, \App\Models\LoanAdjustment::BY_ITSELF, true) && in_array($loan->status, ['Disbursed', 'Active', 'Paid'], true) && auth()->user()->can('loans.reverse'))<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="document.querySelector('#cancelChangeModal form').action = @js(route('loans.adjustments.cancel', $change)); openModal('cancelChangeModal')">Take back</button>@endif</li>
    @endforeach</ul></section>
@endif
@if($loan->cheques->isNotEmpty())
<section class="card"><div class="card-header"><h2 class="font-semibold">Cheques</h2>@can('loans.repay')<a href="{{ route('loans.cheques') }}" class="text-sm text-[#4E5186] hover:underline">All cheques</a>@endcan</div>
    @include('loans._cheques', ['cheques' => $loan->cheques, 'withLoan' => false])</section>
@endif
@foreach($loan->standingOrders->whereNull('stopped_at') as $order)
<section class="card p-5 text-sm flex flex-wrap items-center justify-between gap-3"><span><strong>Paid from savings {{ $order->account?->account_no }} by itself</strong><span class="block {{ $order->last_failed ? 'text-red-700' : 'text-gray-600' }}">{{ $order->last_result ? $order->last_on?->format('d M Y').': '.$order->last_result : 'Looks every night for what is due' }}</span></span>
    @can('savings.transact')<form method="POST" action="{{ route('savings.standing_orders.stop', $order) }}" data-confirm="Stop this standing order?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Stop</button></form>@endcan</section>
@endforeach
