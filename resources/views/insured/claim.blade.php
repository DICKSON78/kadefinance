@extends('portal.layout')
@section('title', $claim->claim_no)
@section('content')
@php $next = $claim->nextStep(); @endphp
<div class="flex justify-between items-start gap-3 mb-4"><div class="min-w-0"><h1 class="text-2xl font-semibold">{{ $claim->cause }}</h1><p class="text-gray-600">{{ $claim->claim_no }}, {{ $claim->policy->policy_no }}</p></div><span class="badge badge-{{ $claim->tone() }} shrink-0">{{ __($claim::SEEN_AS[$claim->status]) }}</span></div>
<section class="card p-4 mb-4"><dl class="grid grid-cols-2 gap-4 text-sm">
    @foreach(array_filter([__('Day of the loss') => $claim->loss_on->format('d/m/Y'), __('Reported') => $claim->notified_on->format('d/m/Y'), __('What was lost or damaged') => $claim->item ? trim($claim->item->description.' '.$claim->item->identifier) : null, __('We will pay') => $claim->approved_amount !== null ? 'TZS '.number_format($claim->approved_amount) : null, __('Paid to you') => $claim->total('Payment') > 0 ? 'TZS '.number_format($claim->total('Payment')) : null]) as $label => $value)<div><dt class="text-gray-600">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>@endforeach
</dl></section>
@if($claim->status === 'Rejected')<section class="card p-4 mb-4"><h2 class="font-semibold mb-1">{{ __('Why it was refused') }}</h2><p class="text-sm">{{ $claim::REFUSALS[$claim->refusal_reason][app()->getLocale() === 'sw' ? 1 : 0] ?? '' }}</p><p class="text-sm text-gray-600 mt-1">{{ $claim->decision_note }}</p><a href="{{ route('insured.letter', [$institution->code, $claim->id]) }}" class="kade-btn kade-btn-outline kade-btn-sm mt-3"><i class="ph ph-file-pdf"></i> {{ __('Letter') }}</a></section>@endif
<h2 class="font-semibold mb-3">{{ __('Steps') }}</h2>
<ol class="card divide-y divide-gray-100">@foreach($claim->steps() as $step)<li class="flex items-center gap-3 p-4 text-sm"><i class="ph-fill {{ $step['done'] ? 'ph-check-circle' : 'ph-circle' }} text-xl shrink-0" style="color:{{ $step['done'] ? '#1B7F52' : '#C9CDE0' }}"></i><span class="min-w-0 flex-1 {{ $next && $next['key'] === $step['key'] ? 'font-semibold' : '' }}">{{ __($step['label']) }}</span><span class="text-gray-600 whitespace-nowrap">{{ $step['done'] ? \Carbon\CarbonImmutable::parse($step['done'])->format('d/m/Y') : '' }}</span></li>@endforeach</ol>
@endsection
