@extends('layouts.app')
@section('title', 'Taxes to pay - FedhaDesk')
@section('content')
@php
    use App\Services\TaxDesk; use App\Services\Taxes; use App\Support\Money;
    $late = $owed->filter(fn ($row) => $row['due']->isPast() && ! $row['due']->isToday());
    $next = $owed->first(fn ($row) => ! $row['due']->isPast() || $row['due']->isToday());
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Taxes to pay" subtitle="What is owed to TRA, the day it is due, and what was handed over"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('taxRules')"><i class="ph ph-sliders-horizontal"></i> Tax rules</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-scales', 'Owed now', Money::short($owed->sum('owed')), $owed->count().' '.Str::plural('payment', $owed->count()).' to make'],
    ['ph-warning', 'Past the day', Money::short($late->sum('owed')), $late->isEmpty() ? 'Nothing is late' : 'TRA adds a fine and interest'],
    ['ph-calendar-check', 'Next due', $next ? $next['due']->format('d M Y') : 'Nothing', $next['name'] ?? 'All is handed over'],
    ['ph-check-circle', 'Paid this year', Money::short($paidThisYear), 'Since January '.today()->year],
]" />
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">To hand over</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Tax</th><th>For</th><th>Due</th><th class="text-right">Amount (TZS)</th><th></th></tr></thead><tbody>
    @forelse($owed as $row)<tr><td class="font-medium">{{ $row['name'] }}</td><td>{{ $row['period'] }}</td><td>@if($late->contains($row))<span class="badge badge-red">{{ $row['due']->format('d M Y') }}</span>@else{{ $row['due']->format('d M Y') }}@endif</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['owed']) }}</td>
        <td><div class="flex justify-end gap-2">@if($row['key'] === 'withholding' || $row['key'] === 'withheld_vat')<a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('accounting.withheld', ['month' => $row['month']]) }}">See who</a>@endif
            @if($row['url'])<a class="kade-btn kade-btn-primary kade-btn-xs" href="{{ $row['url'] }}">Open</a>@else<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="payTax(@js($row['key']), @js($row['month']), @js($row['name'].', '.$row['period'].': TZS '.number_format($row['owed'])))">Hand over</button>@endif</div></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-check-circle" title="Nothing is owed" subtitle="Tax kept back from suppliers and tax in fees appear here month by month." /></td></tr>@endforelse</tbody></table></div>
    @if($payroll > 0 && Route::has('payroll.index'))<div class="px-5 py-4 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3 text-sm"><span>PAYE and other taxes of salaries owed in the books: <strong>TZS {{ number_format($payroll) }}</strong>, due by the 7th</span><a class="kade-btn kade-btn-outline kade-btn-sm" href="{{ route('payroll.index') }}">Open payroll</a></div>@endif
</section>
<x-data-card :rows="$payments" title="Handed over" :count="$payments->total()"><table class="kade-table"><thead><tr><th>Paid on</th><th>Tax</th><th>For</th><th>Reference</th><th>By</th><th class="text-right">Amount (TZS)</th><th></th></tr></thead><tbody>
    @forelse($payments as $payment)<tr class="{{ $payment->reversed_at ? 'opacity-60' : '' }}"><td class="whitespace-nowrap">{{ $payment->paid_on->format('d M Y') }}</td><td>{{ TaxDesk::MONTHLY[$payment->tax][0] ?? 'Income tax' }}</td><td>{{ $payment->period }}</td><td>{{ $payment->reference ?? '—' }}</td><td>{{ $payment->creator?->name ?? '—' }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($payment->amount) }}</td>
        <td class="text-right">@if($payment->reversed_at)<span class="badge badge-gray" title="{{ $payment->reversal_reason }}">Reversed</span>@else<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('undoTax', @js(route('accounting.taxes.reverse', $payment)), @js('TZS '.number_format($payment->amount).' of '.$payment->paid_on->format('d M Y')))">Reverse</button>@endif</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-scales" title="Nothing was handed over yet" /></td></tr>@endforelse</tbody></table></x-data-card>
@if($payments->hasPages())<div class="mt-4">{{ $payments->links() }}</div>@endif

<x-modal id="payTax" icon="ph-scales" title="Hand over the tax"><form method="POST" action="{{ route('accounting.taxes.pay') }}" class="space-y-4">@csrf<input type="hidden" name="tax" id="tax_key"><input type="hidden" name="month" id="tax_month">
    <p class="text-sm font-medium" id="tax_name"></p>@include('accounting._tax_payment', ['id' => 'tax'])
    @include('insurer._buttons', ['modal' => 'payTax', 'label' => 'Record'])</form></x-modal>
<x-reason-form id="undoTax" title="Reverse the payment" />
<x-modal id="taxRules" size="lg" icon="ph-sliders-horizontal" title="Tax rules" subtitle="They count for what is recorded from now on"><form method="POST" action="{{ route('accounting.taxes.rules') }}" class="space-y-5" x-data="{ fee: @js(old('fee_tax', $rules['fee_tax'])), rate: @js(old('fee_rate', $rules['fee_rate'])) }">@csrf
    <div><h3 class="font-semibold mb-3">Kept back when others are paid (%)</h3><div class="grid sm:grid-cols-2 gap-4">@foreach(Taxes::KINDS as $kind => [$name])<x-field :label="$name" :name="'rates_'.$kind"><x-form.input type="number" id="rates_{{ $kind }}" name="rates[{{ $kind }}]" min="0" max="50" step="any" value="{{ old('rates.'.$kind, $rules['rates'][$kind]) }}" required /></x-field>@endforeach</div></div>
    <div class="border-t border-gray-100 pt-4"><h3 class="font-semibold mb-3">VAT</h3>
        <label class="flex items-start gap-3 text-sm mb-3"><input type="checkbox" class="mt-0.5" name="vat_registered" value="1" @checked($rules['vat_registered'])><span>We are registered for VAT, so VAT that suppliers charge can be claimed back</span></label>
        <label class="flex items-start gap-3 text-sm mb-3"><input type="checkbox" class="mt-0.5" name="vat_agent" value="1" @checked($rules['vat_agent'])><span>TRA appointed us to keep back VAT. Only those named in its notice do so.</span></label>
        <div class="grid sm:grid-cols-2 gap-4">@foreach(Taxes::VAT_KINDS as $kind => [$name])<x-field :label="'VAT kept back on '.strtolower($name).' (%)'" :name="'vat_rates_'.$kind"><x-form.input type="number" id="vat_rates_{{ $kind }}" name="vat_rates[{{ $kind }}]" min="0" max="18" step="any" value="{{ old('vat_rates.'.$kind, $rules['vat_rates'][$kind]) }}" required /></x-field>@endforeach</div></div>
    <div class="border-t border-gray-100 pt-4"><h3 class="font-semibold mb-3">Tax inside our own fees</h3><div class="grid sm:grid-cols-3 gap-4">
        <x-field label="Which tax" name="fee_tax" hint="Interest on loans carries neither"><x-form.select id="fee_tax" name="fee_tax" x-model="fee" @change="rate = fee === 'vat' ? {{ Taxes::VAT_RATE }} : {{ Taxes::EXCISE_RATE }}"><option value="none">None</option><option value="vat">VAT</option><option value="excise">Excise duty (Tier 1)</option></x-form.select></x-field>
        <div x-show="fee !== 'none'"><x-field label="Rate (%)" name="fee_rate"><x-form.input type="number" id="fee_rate" name="fee_rate" min="0" max="50" step="any" x-model="rate" /></x-field></div>
        <div x-show="fee !== 'none'"><x-field label="Counted from" name="fee_from" :error="$errors->first('fee_from')"><x-form.input type="month" id="fee_from" name="fee_from" value="{{ old('fee_from', $rules['fee_from'] ?? today()->format('Y-m')) }}" /></x-field></div></div>
        <div class="mt-3 grid sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto" x-show="fee !== 'none'" x-cloak>@foreach($incomeAccounts as $account)<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="fee_codes[]" value="{{ $account->code }}" @checked(in_array($account->code, old('fee_codes', $rules['fee_codes']), true))> {{ $account->name }}</label>@endforeach</div></div>
    @include('insurer._buttons', ['modal' => 'taxRules', 'label' => 'Save'])</form></x-modal>
@push('scripts')
<script>
    function payTax(tax, month, name) {
        document.getElementById('tax_key').value = tax;
        document.getElementById('tax_month').value = month;
        document.getElementById('tax_name').textContent = name;
        openModal('payTax');
    }
    @if($errors->any() && old('rates')) openModal('taxRules'); @endif
</script>
@endpush
@endsection
