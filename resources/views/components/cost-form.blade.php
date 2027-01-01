@props(['action', 'rules', 'vendors', 'modal', 'label', 'spread' => true])
{{-- A cost: the fields of the page, then its receipt and taxes. The slot binds its amount to `amount` and whoever is paid to `who`. --}}
@php
    use App\Services\Taxes;
    $known = $vendors->mapWithKeys(fn ($vendor) => [$vendor->name => ['tin' => $vendor->tin ?? '', 'kind' => $vendor->withholding ?? '']]);
    $hasTax = old('vat') || old('withholding') || old('tin') || old('receipt_no') || (int) old('spread_months', 1) > 1;
@endphp
<form method="POST" action="{{ $action }}" class="space-y-4" x-data="{
        amount: @js(old('amount', '')), who: @js(old('payee', old('supplier', ''))), tin: @js(old('tin', '')), vat: @js(old('vat', '')), kind: @js(old('withholding', '')), kept: @js(old('vat_kept', '')), more: @js((bool) $hasTax),
        known: @js($known), rates: @js($rules['rates']), vatRates: @js($rules['vat_rates']),
        meet() { const one = this.known[this.who]; if (one) { this.tin = this.tin || one.tin; this.kind = this.kind || one.kind; if (this.kind || this.tin) this.more = true; } },
        get base() { return (parseFloat(this.amount) || 0) - (parseFloat(this.vat) || 0) },
        get tax() { return Math.round(this.base * (this.rates[this.kind] || 0) / 100) },
        get vatTax() { return Math.min(parseFloat(this.vat) || 0, Math.round(this.base * (this.vatRates[this.kept] || 0) / 100)) },
        money(amount) { return 'TZS ' + Math.round(amount).toLocaleString() },
    }">
    @csrf
    <datalist id="{{ $modal }}Known">@foreach($vendors as $vendor)<option value="{{ $vendor->name }}"></option>@endforeach</datalist>
    <div class="grid sm:grid-cols-2 gap-4">{{ $slot }}</div>
    <button type="button" class="kade-chip" :class="more && 'active'" @click="more = ! more" :aria-expanded="more"><i class="ph ph-receipt"></i> Receipt, tax and months</button>
    <div class="grid sm:grid-cols-2 gap-4" x-show="more" x-cloak>
        <x-field label="EFD receipt number" name="receipt_no" hint="A cost without a fiscal receipt may be refused by TRA"><x-form.input id="{{ $modal }}_receipt" name="receipt_no" maxlength="60" value="{{ old('receipt_no') }}" /></x-field>
        <x-field label="TIN of whoever is paid" name="tin"><x-form.input id="{{ $modal }}_tin" name="tin" maxlength="20" x-model="tin" /></x-field>
        <x-field label="VAT in the amount (TZS)" name="vat" :error="$errors->first('vat')">
            <div class="flex gap-2"><x-form.input type="number" id="{{ $modal }}_vat" name="vat" min="0" step="0.01" x-model="vat" /><button type="button" class="kade-btn kade-btn-outline" @click="vat = ((parseFloat(amount) || 0) * {{ Taxes::VAT_RATE }} / {{ 100 + Taxes::VAT_RATE }}).toFixed(2)">{{ Taxes::VAT_RATE }}%</button></div></x-field>
        <x-field label="Tax to keep back" name="withholding"><x-form.select id="{{ $modal }}_kind" name="withholding" x-model="kind"><option value="">None</option>@foreach(Taxes::KINDS as $kind => [$name])<option value="{{ $kind }}">{{ $name }} ({{ $rules['rates'][$kind] }}%)</option>@endforeach</x-form.select></x-field>
        @if($rules['vat_agent'])<div x-show="parseFloat(vat) > 0"><x-field label="VAT to keep back" name="vat_kept"><x-form.select id="{{ $modal }}_vat_kept" name="vat_kept" x-model="kept"><option value="">None</option>@foreach(Taxes::VAT_KINDS as $kind => [$name])<option value="{{ $kind }}">{{ $name }} ({{ $rules['vat_rates'][$kind] }}%)</option>@endforeach</x-form.select></x-field></div>@endif
        @if($spread)<x-field label="Months it covers" name="spread_months" hint="More than one: it is a cost of each month, starting with the month of the date"><x-form.input type="number" id="{{ $modal }}_months" name="spread_months" min="1" max="60" value="{{ old('spread_months', 1) }}" /></x-field>@endif
        @if($rules['vat_registered'])<label class="flex items-center gap-3 text-sm sm:col-span-2" x-show="parseFloat(vat) > 0"><input type="checkbox" name="vat_claimed" value="1" @checked(old('vat_claimed'))> We claim this VAT back, so it is not a cost</label>@endif
    </div>
    <p class="notice notice-info !flex-nowrap" x-show="tax + vatTax > 0" x-cloak><i class="ph ph-info"></i><span><strong x-text="money((parseFloat(amount) || 0) - tax - vatTax)"></strong> goes to them. <span x-text="money(tax + vatTax)"></span> is kept back and handed to TRA.</span></p>
    @include('insurer._buttons', ['modal' => $modal, 'label' => $label])
</form>
