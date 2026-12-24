@extends('layouts.app')

@section('title', 'Discharge voucher '.$claim->claim_no.' - FedhaDesk')

@section('content')
@php $company = \App\Support\Tenant::institution()?->name ?? 'the company'; @endphp
<div class="no-print"><x-page-head title="Discharge voucher" :subtitle="$claim->claim_no" :backUrl="route('ins.claims.show', $claim)" /></div>
<article class="invoice max-w-3xl mx-auto">
    @include('insurer._paper_head', ['title' => 'Discharge voucher', 'number' => 'Claim '.$claim->claim_no])
    <div class="px-5 sm:px-7">
        <dl class="space-y-2">@foreach(array_filter(['Policy' => $claim->policy->policy_no.', '.$claim->policy->product->name, 'Insured' => $claim->policy->customer->name, 'Claimant' => $claim->claimant_name, 'Item' => $claim->item ? trim($claim->item->description.' '.$claim->item->identifier) : null, 'Date of loss' => $claim->loss_on->format('d M Y'), 'Cause' => $claim->cause, 'Assessed loss' => 'TZS '.number_format($claim->assessed_amount, 2), 'Excess' => 'TZS '.number_format($claim->excess, 2)]) as $label => $value)<div class="flex justify-between gap-6"><dt>{{ $label }}</dt><dd class="text-right">{{ $value }}</dd></div>@endforeach</dl>
        <div class="invoice-due !mt-5"><span>Offered in settlement</span><span class="tabular-nums">TZS {{ number_format($claim->approved_amount, 2) }}</span></div>
        <p class="text-sm mt-6">I accept TZS {{ number_format($claim->approved_amount, 2) }} from {{ $company }} as full and final settlement of this claim. Once it is paid, I have no further claim against {{ $company }} for this loss, and it may recover the loss from whoever caused it.</p>
        <p class="text-sm mt-4">☐ I accept &nbsp;&nbsp;&nbsp; ☐ I do not accept, because: ______________________________________</p>
        <p class="text-sm text-gray-600 mt-4">Please return this within 7 days.</p>
    </div>
    @include('insurer._signatures', ['signers' => ['Claimant', 'For '.$company]])
</article>
@endsection
