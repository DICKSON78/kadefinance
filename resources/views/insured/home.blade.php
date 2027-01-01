@extends('portal.layout')
@section('title', __('My insurance'))
@section('content')
<h1 class="text-2xl font-semibold mb-5">{{ $insured->name }}</h1>
<h2 class="font-semibold mb-3">{{ __('Policies') }}</h2>
<div class="space-y-3 mb-6">@forelse($policies as $policy)
    @php $owed = $policy->balance(); $late = $policy->overdueOn(today()->toDateString()); @endphp
    <a href="{{ route('insured.policy', [$institution->code, $policy->id]) }}" class="card p-4 block">
        <div class="flex justify-between items-start gap-3"><div class="min-w-0"><p class="font-semibold">{{ $policy->product->name }}</p><p class="text-sm text-gray-600">{{ $policy->policy_no }}</p></div><span class="badge badge-{{ $policy->tone() }} shrink-0">{{ __($policy->stage()) }}</span></div>
        <p class="mt-3 text-sm text-gray-600">{{ __('From :from to :to', ['from' => $policy->starts_on->format('d/m/Y'), 'to' => $policy->ends_on->format('d/m/Y')]) }}</p>
        @if($late > 0)<p class="text-sm text-red-700 font-medium">{{ __('Late: :amount', ['amount' => 'TZS '.number_format($late)]) }}</p>@elseif($owed > 0)<p class="text-sm text-gray-600">{{ __('You owe :amount', ['amount' => 'TZS '.number_format($owed)]) }}</p>@endif
    </a>
@empty<div class="card p-4 text-sm text-gray-600">{{ __('You have no policy.') }}</div>@endforelse</div>
<h2 class="font-semibold mb-3">{{ __('Claims') }}</h2>
<div class="space-y-3">
    @foreach($reports as $report)<div class="card p-4"><div class="flex justify-between items-start gap-3"><div class="min-w-0"><p class="font-semibold">{{ $report->cause }}</p><p class="text-sm text-gray-600">{{ $report->policy->policy_no }}, {{ $report->loss_on->format('d/m/Y') }}</p></div><span class="badge badge-{{ $report->tone() }} shrink-0">{{ $report->status === 'New' ? __('We got it') : __('Closed') }}</span></div>@if($report->answer)<p class="mt-2 text-sm">{{ $report->answer }}</p>@endif</div>@endforeach
    @forelse($claims as $claim)<a href="{{ route('insured.claim', [$institution->code, $claim->id]) }}" class="card p-4 flex justify-between items-start gap-3"><span class="min-w-0"><b class="font-semibold block">{{ $claim->cause }}</b><span class="text-sm text-gray-600">{{ $claim->claim_no }}, {{ $claim->loss_on->format('d/m/Y') }}</span></span><span class="badge badge-{{ $claim->tone() }} shrink-0">{{ __($claim::SEEN_AS[$claim->status]) }}</span></a>
    @empty @if($reports->isEmpty())<div class="card p-4 text-sm text-gray-600">{{ __('You have no claim.') }}</div>@endif @endforelse
</div>
@endsection
