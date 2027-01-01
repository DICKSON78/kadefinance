@extends('layouts.app')
@section('title', 'Income tax '.$year.' - FedhaDesk')
@section('content')
@php
    use App\Services\IncomeTaxes; use App\Support\Money; use App\Support\Sheet;
    $isOver = $year < today()->year;
    $toPost = round($tax - $charged, 2);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Income tax {{ $year }}" subtitle="From the profit in the books to what TRA is owed"><x-slot:actions>
    <a href="{{ route('accounting.income_tax', ['year' => $year - 1]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-caret-left"></i> {{ $year - 1 }}</a><a href="{{ route('accounting.income_tax', ['year' => $year + 1]) }}" class="kade-btn kade-btn-outline">{{ $year + 1 }} <i class="ph ph-caret-right"></i></a>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('payIncome')"><i class="ph ph-hand-coins"></i> Record a payment</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-chart-line-up', $profit < 0 ? 'Loss in the books' : 'Profit in the books', Money::short(abs($profit)), 'Before income tax'],
    ['ph-scales', 'Tax of the year', Money::short($tax), $isLeast ? IncomeTaxes::LEAST_RATE.'% of all income, after years of loss' : IncomeTaxes::RATE.'% of what is taxed'],
    ['ph-check-circle', 'Paid', Money::short($paid), $payments->count().' '.Str::plural('payment', $payments->count())],
    ['ph-calendar-check', $left < 0 ? 'Paid too much' : 'Left to pay', Money::short(abs($left)), $saved?->filed_on ? 'Return sent on '.$saved->filed_on->format('d M Y') : 'Return due '.$returnDue->format('d M Y')],
]" />
<div class="grid lg:grid-cols-2 gap-4 mb-4 [&>*]:min-w-0">
    <form method="POST" action="{{ route('accounting.income_tax.save', $year) }}" class="card" x-data="{ rows: @js(array_values($adjustments)) }">@csrf
        <div class="card-header"><h2 class="font-semibold">How the tax is reached</h2></div>
        <div class="p-5 space-y-4 text-sm">
            <div class="flex justify-between gap-3"><span>{{ $profit < 0 ? 'Loss' : 'Profit' }} in the books</span><strong class="tabular-nums">{{ Sheet::figure($profit) }}</strong></div>
            <div class="space-y-2"><p class="form-label !mb-0">Added back, or taken off with a minus</p>
                <template x-for="(row, index) in rows" :key="index"><div class="flex gap-2"><x-form.input ::name="`adjustments[${index}][label]`" x-model="row.label" placeholder="Fines, gifts" aria-label="What" required /><div class="w-44 shrink-0"><x-form.input type="number" step="0.01" class="text-right" ::name="`adjustments[${index}][amount]`" x-model="row.amount" aria-label="Amount" required /></div><button type="button" class="kade-icon-btn kade-icon-btn-red" @click="rows.splice(index, 1)" aria-label="Remove"><i class="ph ph-trash"></i></button></div></template>
                <input type="hidden" name="adjustments[99][label]" value=""><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="rows.push({ label: '', amount: '' })"><i class="ph ph-plus"></i> Add a line</button></div>
            <x-field label="Wear and tear allowance (TZS)" name="allowance" :hint="'The register of assets gives '.number_format($classes->sum('allowance')).'. Of a private car only the first TZS 30 million counts.'"><x-form.input type="number" id="allowance" name="allowance" min="0" step="0.01" value="{{ $allowance }}" /></x-field>
            <x-field label="Losses of earlier years used (TZS)" name="losses_used" hint="As agreed on earlier returns"><x-form.input type="number" id="losses_used" name="losses_used" min="0" step="0.01" value="{{ $saved?->losses_used ?: '' }}" /></x-field>
            <div class="border-t border-gray-100 pt-4 space-y-2"><div class="flex justify-between"><span>What is taxed</span><strong class="tabular-nums">{{ Sheet::figure($taxable) }}</strong></div><div class="flex justify-between text-base"><strong>Tax{{ $isOver ? '' : ' so far' }}</strong><strong class="tabular-nums">TZS {{ number_format($tax) }}</strong></div></div>
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center">Save</button>
            @if($isChanged)<button type="submit" name="from_books" value="1" formnovalidate class="kade-btn kade-btn-outline w-full justify-center">Take the figures from the books again</button>@endif
        </div>
    </form>
    <div class="space-y-4">
        <section class="card"><div class="card-header"><h2 class="font-semibold">Four parts of the estimate</h2></div><div class="p-5">
            <form method="POST" action="{{ route('accounting.income_tax.save', $year) }}" class="flex flex-wrap items-end gap-3 mb-4">@csrf<div class="flex-1 min-w-48"><x-field label="Tax expected for {{ $year }} (TZS)" name="estimate" hint="Sent to TRA by the end of March, and changed when the year turns out otherwise"><x-form.input type="number" id="estimate" name="estimate" min="0" step="0.01" value="{{ $estimate ?: '' }}" required /></x-field></div><button class="kade-btn kade-btn-outline">Save</button></form>
            <div data-plain class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Due</th><th class="text-right">Part</th><th class="text-right">Paid</th><th></th></tr></thead><tbody>@foreach($parts as $part)<tr><td>{{ $part['due']->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($part['amount']) }}</td><td class="text-right tabular-nums">{{ number_format($part['paid']) }}</td><td class="text-right">@if($part['owed'] > 0)<button type="button" class="kade-btn kade-btn-{{ $part['due']->isPast() ? 'primary' : 'outline' }} kade-btn-xs" onclick="payPart(@js($part['period']), {{ $part['owed'] }})">Pay</button>@elseif($part['amount'] > 0)<span class="badge badge-green">Paid</span>@endif</td></tr>@endforeach</tbody></table></div></div></section>
        <section class="card p-5"><h2 class="font-semibold mb-1">In the books</h2><p class="text-sm text-gray-600 mb-4">The books carry TZS {{ number_format($charged) }} as the tax of {{ $year }}.@if($toPost != 0) TZS {{ number_format(abs($toPost)) }} {{ $toPost > 0 ? 'is missing' : 'is too much' }}.@endif</p>
            @if($toPost != 0)<form method="POST" action="{{ route('accounting.income_tax.charge', $year) }}">@csrf<button class="kade-btn kade-btn-outline"><i class="ph ph-notebook"></i> Write it in the books</button></form>@else<span class="badge badge-green">The books agree</span>@endif</section>
    </div>
</div>
@if($classes->isNotEmpty())<x-data-card title="Wear and tear by class"><table class="kade-table"><thead><tr><th>Class</th><th class="text-right">Rate</th><th class="text-right">At the start</th><th class="text-right">Bought</th><th class="text-right">Sold for</th><th class="text-right">Allowance</th><th class="text-right">Left</th></tr></thead><tbody>@foreach($classes as $class => $row)<tr><td class="font-medium">{{ $class }}</td><td class="text-right">{{ $row['rate'] }}%</td>@foreach(['opening', 'added', 'sold', 'allowance', 'closing'] as $part)<td class="text-right tabular-nums">{{ number_format($row[$part]) }}</td>@endforeach</tr>@endforeach</tbody></table></x-data-card>@endif
<section class="card p-5 mt-4"><form method="POST" action="{{ route('accounting.income_tax.save', $year) }}" class="flex flex-wrap items-end gap-3">@csrf<div><x-field label="Return sent on" name="filed_on"><x-form.input type="date" id="filed_on" name="filed_on" max="{{ today()->toDateString() }}" value="{{ $saved?->filed_on?->toDateString() }}" /></x-field></div><div class="flex-1 min-w-48"><x-field label="Reference of the return" name="reference"><x-form.input id="return_reference" name="reference" maxlength="100" value="{{ $saved?->reference }}" /></x-field></div><button class="kade-btn kade-btn-outline">Save</button></form></section>
<x-modal id="payIncome" icon="ph-hand-coins" title="Income tax handed over"><form method="POST" action="{{ route('accounting.income_tax.pay', $year) }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="For" name="period" required><x-form.select id="tax_period" name="period">@foreach([1 => 'March', 2 => 'June', 3 => 'September', 4 => 'December'] as $quarter => $month)<option value="{{ $year }}-Q{{ $quarter }}">Part {{ $quarter }}, {{ $month }}</option>@endforeach<option value="{{ $year }}-END">What was left, with the return</option></x-form.select></x-field><x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="tax_amount" name="amount" min="1" step="0.01" required /></x-field></div>
    @include('accounting._tax_payment', ['id' => 'income']) @include('insurer._buttons', ['modal' => 'payIncome', 'label' => 'Record'])</form></x-modal>
@push('scripts')
<script>
    function payPart(period, amount) {
        document.getElementById('tax_period').value = period;
        document.getElementById('tax_amount').value = amount;
        openModal('payIncome');
    }
</script>
@endpush
@endsection
