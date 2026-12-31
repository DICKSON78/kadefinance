@props(['loan', 'name' => 'amount', 'id' => 'amount', 'value' => '', 'min' => 1, 'max' => null])
{{-- An amount in shillings; on a loan in another currency it can be typed in that currency too. --}}
@if($loan->isForeign())
@php $rate = (float) $loan->fx_rate; $cents = $rate >= 100 ? 2 : 0; @endphp
<div class="grid sm:grid-cols-2 gap-3" x-data="{ home: @js((string) $value), other: '', rate: {{ $rate }}, toOther() { this.other = Number(this.home) ? String(+(Number(this.home) / this.rate).toFixed({{ $cents }})) : '' }, toHome() { this.home = Number(this.other) ? String(Math.round(Number(this.other) * this.rate)) : '' } }" x-init="toOther()">
    <div><x-form.input type="number" :id="$id.'_fx'" min="0" step="any" x-model="other" @input="toHome()" aria-label="Amount in {{ $loan->currency }}" /><p class="form-help">{{ $loan->currency }}</p></div>
    <div><x-form.input type="number" :id="$id" :name="$name" :min="$min" :max="$max" step="any" x-model="home" @input="toOther()" required /><p class="form-help">TZS, at {{ number_format($rate, 2) }}</p></div>
</div>
@else
<x-form.input type="number" :id="$id" :name="$name" :min="$min" :max="$max" step="any" :value="$value" required placeholder="0" />
@endif
