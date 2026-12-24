@extends('layouts.app')

@section('title', $receipt->receipt_no.' - FedhaDesk')

@section('content')
@php $refund = $receipt->kind === 'Refund'; @endphp
<div class="no-print"><x-page-head :title="$receipt->receipt_no" :backUrl="route('ins.policies.show', $receipt->policy)" /></div>
<article class="invoice max-w-3xl mx-auto">
    @include('insurer._paper_head', ['title' => $refund ? 'Premium refund' : 'Premium receipt', 'number' => 'No. '.$receipt->receipt_no])
    @if($receipt->reversed_at)<p class="px-5 sm:px-7 pb-4 font-semibold text-red-800">Reversed on {{ $receipt->reversed_at->format('d M Y') }}: {{ $receipt->reverse_reason }}</p>@endif
    <div class="px-5 sm:px-7 pb-8">
        <dl class="space-y-2">
            @foreach(array_filter([$refund ? 'Paid to' : 'Received from' => $receipt->policy->customer->name, 'Policy' => $receipt->policy->policy_no.', '.$receipt->policy->product->name, 'Date' => $receipt->received_on->format('d M Y'), 'Method' => str_replace('_', ' ', $receipt->method), 'Reference' => $receipt->reference, 'Recorded by' => $receipt->author?->name]) as $label => $value)<div class="flex justify-between gap-6"><dt>{{ $label }}</dt><dd class="text-right">{{ $value }}</dd></div>@endforeach
        </dl>
        <div class="invoice-due !mt-5"><span>Amount</span><span class="tabular-nums">TZS {{ number_format($receipt->amount, 2) }}</span></div>
        <p class="text-sm text-gray-600 mt-3">{{ $receipt->policy->balance() > 0 ? 'Still to pay on this policy: TZS '.number_format($receipt->policy->balance(), 2) : 'This policy is fully paid.' }}</p>
    </div>
</article>
@endsection
