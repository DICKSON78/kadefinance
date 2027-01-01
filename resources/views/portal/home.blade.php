@extends('portal.layout')
@section('title', __('My accounts'))
@section('content')
@php $tones = ['Pending' => 'amber', 'Approved' => 'blue', 'Disbursed' => 'green', 'Active' => 'green', 'Paid' => 'gray', 'Written_Off' => 'red']; @endphp
<h1 class="text-2xl font-semibold mb-5">{{ $client->full_name }}</h1>
@if($meetings->isNotEmpty())<h2 class="font-semibold mb-3">{{ __('Online meetings') }}</h2><div class="space-y-3 mb-6">@foreach($meetings as $place)@php $isOn = $place->meeting->status === 'Live'; @endphp<a href="{{ route('portal.meeting', [$institution->code, $place->online_meeting_id]) }}" class="card p-4 flex justify-between items-center gap-3 {{ $isOn ? 'meet-live' : '' }}"><span class="min-w-0"><b class="font-semibold block">{{ $place->meeting->title }}</b><span class="text-sm text-gray-600">{{ $place->meeting->group->name }}, {{ $isOn ? __('running now') : $place->meeting->starts_at->format('d/m/Y, H:i') }}</span></span><span class="kade-btn {{ $isOn ? 'kade-btn-primary' : 'kade-btn-outline' }} shrink-0"><i class="ph ph-video-camera"></i> {{ $isOn ? __('Join') : __('Open') }}</span></a>@endforeach</div>@endif
<h2 class="font-semibold mb-3">{{ __('Loans') }}</h2>
<div class="space-y-3 mb-6">
    @foreach($asked as $lead)<div class="card p-4 text-sm">{{ __('You asked for :amount. We will call you.', ['amount' => 'TZS '.number_format((float) $lead->amount)]) }}</div>@endforeach
    @forelse($loans as $loan)
        @php $running = in_array($loan->status, ['Disbursed', 'Active'], true); $next = $running ? $loan->nextInstallment : null; @endphp
        <a href="{{ route('portal.loan', [$institution->code, $loan->id]) }}" class="card p-4 block">
            <div class="flex justify-between items-start gap-3"><div class="min-w-0"><p class="font-semibold">{{ $loan->product?->name }}</p><p class="text-sm text-gray-600">{{ $loan->loan_no }}</p></div><span class="badge badge-{{ $tones[$loan->status] }} shrink-0">{{ __(str_replace('_', ' ', $loan->status)) }}</span></div>
            <p class="mt-3 text-lg font-semibold tabular-nums">TZS {{ number_format($running ? $loan->outstanding_balance : (float) $loan->approved_amount) }}</p>
            @if($next)<p class="text-sm {{ $next->due_date?->isPast() && ! $next->due_date->isToday() ? 'text-red-700 font-medium' : 'text-gray-600' }}">{{ __('Next: :amount on :date', ['amount' => 'TZS '.number_format($next->balance), 'date' => $next->due_date?->format('d/m/Y')]) }}</p>@endif
        </a>
    @empty @if($asked->isEmpty())<div class="card p-4 text-sm text-gray-600">{{ __('You have no loan.') }}</div>@endif @endforelse
</div>
<h2 class="font-semibold mb-3">{{ __('Savings') }}</h2>
<div class="space-y-3 mb-6">@forelse($savings as $account)<div class="card p-4 flex justify-between items-center gap-3"><div class="min-w-0"><p class="font-semibold">{{ $account->product?->name }}</p><p class="text-sm text-gray-600">{{ $account->account_no }}</p></div><p class="font-semibold tabular-nums whitespace-nowrap">TZS {{ number_format($account->balance) }}</p></div>@empty<div class="card p-4 text-sm text-gray-600">{{ __('You have no savings account.') }}</div>@endforelse</div>
@if($places->isNotEmpty())<h2 class="font-semibold mb-3">{{ __('Savings groups') }}</h2><div class="space-y-3 mb-6">@foreach($places as $place)<a href="{{ route('portal.group', [$institution->code, $place->id]) }}" class="card p-4 flex justify-between items-center gap-3"><span class="min-w-0"><b class="font-semibold block">{{ $place->group->name }}</b><span class="text-sm {{ $place->owed > 0 ? 'text-amber-800' : 'text-gray-600' }}">{{ $place->owed > 0 ? __('You owe :amount', ['amount' => 'TZS '.number_format($place->owed)]) : __('You owe nothing') }}</span></span><span class="text-right whitespace-nowrap"><b class="font-semibold tabular-nums block">TZS {{ number_format($place->share_capital) }}</b><span class="text-sm text-gray-600">{{ __('Shares') }}</span></span></a>@endforeach</div>@endif
@if($shares->isNotEmpty())<h2 class="font-semibold mb-3">{{ __('Shares') }}</h2><div class="space-y-3">@foreach($shares as $account)<div class="card p-4 flex justify-between items-center gap-3"><p class="font-semibold">{{ $account->product->name }}</p><p class="tabular-nums whitespace-nowrap">{{ number_format($account->shares) }}, TZS {{ number_format($account->paid_in) }}</p></div>@endforeach</div>@endif
@endsection
