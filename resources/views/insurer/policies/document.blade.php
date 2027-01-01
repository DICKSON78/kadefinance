@extends('layouts.app')

@section('title', $policy->number().' - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    use App\Services\Insurance\Rating;
    $quote = $policy->isQuote();
    $product = $policy->product;
    $names = Product::ITEMS[$product->class] ?? ['Item', 'Number or address'];
    $lines = fn (?string $text) => array_filter(array_map('trim', explode("\n", (string) $text)));
    // A policy shows what was charged so far; a quotation what it would cost.
    $money = $quote ? $charges : ['premium' => $policy->transactions->sum('premium'), 'vat' => $policy->transactions->sum('vat'), 'levy' => $policy->transactions->sum('levy'), 'stamp_duty' => $policy->transactions->sum('stamp_duty'), 'total' => $policy->billed()];
@endphp
<div class="no-print"><x-page-head :title="$quote ? 'Quotation' : 'Policy document'" :subtitle="$policy->number()" :backUrl="route('ins.policies.show', $policy)" /></div>
<article class="invoice max-w-5xl mx-auto">
    @include('partials.paper-head', ['title' => $quote ? 'Quotation' : 'Policy schedule', 'number' => 'No. '.$policy->number()])
    @if($policy->status === 'Cancelled')<p class="px-5 sm:px-7 pb-4 font-semibold text-red-800">Cancelled from {{ $policy->cancelled_on->format('d M Y') }}</p>@endif
    <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 pb-6">
        <div class="text-sm">
            <p class="text-gray-600 mb-1">Insured</p>
            <p class="text-base font-semibold">{{ $policy->customer->name }}</p>
            <p class="text-gray-600">{{ $policy->customer->customer_no }}</p>
            <p class="text-gray-600">{{ $policy->customer->phone }}</p>
            <p class="text-gray-600">{{ $policy->customer->location }}</p>
        </div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 sm:justify-self-end">
            <dt>Product</dt><dd>{{ $product->name }} ({{ $product->class }})</dd>
            <dt>Cover from</dt><dd>{{ $policy->starts_on->format('d M Y') }}, 00:00</dd>
            <dt>Cover to</dt><dd>{{ $policy->ends_on->format('d M Y') }}, 24:00</dd>
            <dt>Excess</dt><dd>{{ Rating::percent($product->excess_rate) }} of the loss, at least TZS {{ number_format($product->excess_min) }}</dd>
            <dt>Sold by</dt><dd>{{ $policy->intermediary?->name ?? 'The company' }}</dd>
            <dt>{{ $quote ? 'Written' : 'Issued' }}</dt><dd>{{ ($quote ? $policy->created_at : $policy->issued_at)->format('d M Y') }}</dd>
        </dl>
    </div>
    <div class="overflow-x-auto"><table data-plain class="invoice-lines">
        <thead><tr><th>{{ $names[0] }}</th><th>{{ $names[1] }}</th><th class="num">Rate</th><th class="num">Sum insured (TZS)</th></tr></thead>
        <tbody>
            @foreach($policy->items->whereNull('removed_on') as $item)<tr><td class="wrap">{{ $item->description }}</td><td>{{ $item->identifier ?? '—' }}@foreach(array_filter([$item->vehicle(), $item->chassis ? 'Chassis '.$item->chassis : null, $item->sticker_no ? 'Sticker '.$item->sticker_no : null, $item->cover_note_no ? 'Cover note '.$item->cover_note_no : null]) as $line)<br><small>{{ $line }}</small>@endforeach</td><td class="num">{{ Rating::percent($item->rate) }}</td><td class="num">{{ number_format($item->sum_insured) }}</td></tr>@endforeach
            <tr class="is-total"><td colspan="3">Total sum insured</td><td class="num">{{ number_format($policy->sum_insured) }}</td></tr>
        </tbody>
    </table></div>
    <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 py-6">
        <div class="text-sm">
            @if($policy->beneficiaries->isNotEmpty())
                <h2 class="font-semibold mb-2">Beneficiaries</h2>
                <ul class="space-y-1 mb-4">@foreach($policy->beneficiaries as $person)<li>{{ $person->name }}, {{ $person->relationship }}, {{ Rating::percent($person->share) }}</li>@endforeach</ul>
            @endif
            @if(! $quote && $policy->instalmentPlan->count() > 1)
                <h2 class="font-semibold mb-2">Payment plan</h2>
                <ul class="space-y-1">@foreach($policy->instalmentPlan as $row)<li class="flex justify-between gap-6 max-w-xs"><span>{{ $row->due_on->format('d M Y') }}</span><span class="tabular-nums">{{ number_format($row->amount) }}</span></li>@endforeach</ul>
            @elseif($quote && $policy->instalments > 1)<p>Paid in {{ $policy->instalments }} monthly payments.</p>@endif
        </div>
        <dl class="space-y-1.5">
            @foreach(['Premium' => $money['premium'], 'VAT' => $money['vat'], 'Insurance levy' => $money['levy'], 'Stamp duty' => $money['stamp_duty']] as $label => $amount)<div class="flex justify-between"><dt>{{ $label }}</dt><dd class="tabular-nums">{{ number_format($amount, 2) }}</dd></div>@endforeach
            <div class="invoice-due"><span>Total</span><span class="tabular-nums">TZS {{ number_format($money['total'], 2) }}</span></div>
        </dl>
    </div>
    @if($product->covers || $product->exclusions)
        <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 pb-6 text-sm">
            @foreach(['What is covered' => $product->covers, 'What is not covered' => $product->exclusions] as $title => $text)@if($text)<div><h2 class="font-semibold mb-2">{{ $title }}</h2><ul class="list-disc pl-5 space-y-1">@foreach($lines($text) as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif @endforeach
        </div>
    @endif
    <p class="px-5 sm:px-7 text-sm text-gray-600">{{ $quote ? 'This is an offer. Cover starts only when the policy is issued.' : 'Report a loss at once, and in writing within '.\App\Models\Insurance\Claim::REPORT_DAYS.' days.' }}</p>
    @include('insurer._signatures', ['signers' => ['For the insured', 'For '.(\App\Support\Tenant::institution()?->name ?? 'the company')]])
</article>
@endsection
