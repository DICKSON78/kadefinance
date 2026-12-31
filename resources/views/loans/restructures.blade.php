@extends('layouts.app')
@section('title', 'New terms - '.$loan->loan_no)
@section('content')
<x-page-head icon="ph-arrows-clockwise" title="New terms" :subtitle="$loan->loan_no.', '.$loan->client?->full_name" :backUrl="route('loans.show', $loan)" />

@if($problem)
    <x-section icon="ph-info" title="Not possible now"><p class="text-sm">{{ $problem }}</p></x-section>
@else
@php
    $interest = max(0, $owed['interest']); $charges = round($owed['fees'] + $owed['penalty'], 2); $unit = $loan->tenor_unit ?? 'months';
    $start = ['principal' => (float) $loan->outstandingPrincipal, 'interest' => $interest, 'charges' => $charges];
@endphp
<form action="{{ route('loans.restructure.store', $loan) }}" method="POST" class="grid lg:grid-cols-3 gap-4 items-start" data-confirm="Give this loan its new terms? The installments are written again."
    x-data="{ owed: @js($start), type: @js(old('type', 'tenure_extension')), off: { principal: @js(old('arrears_forgiven', '')), interest: @js(old('interest_forgiven', '')), charges: @js(old('charges_forgiven', '')) }, fee: @js(old('fee', '')), get forgiven() { return ['principal', 'interest', 'charges'].reduce((sum, part) => sum + (Number(this.off[part]) || 0), 0) }, get left() { return this.owed.principal + this.owed.interest + this.owed.charges - this.forgiven + (Number(this.fee) || 0) }, money: (value) => Math.round(value).toLocaleString() }">
    @csrf
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <x-section icon="ph-calendar-dots" title="Terms" subtitle="They count from today">
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="What changes" name="type" required><x-form.select id="type" name="type" x-model="type" required><option value="tenure_extension">More time</option><option value="rate_revision">Another interest rate</option><option value="principal_reduction">Less principal</option><option value="repayment_holiday">Nothing to pay for a while</option></x-form.select></x-field>
                <x-field label="Reason" name="reason" required :error="$errors->first('reason')"><x-form.input id="reason" name="reason" maxlength="500" value="{{ old('reason') }}" placeholder="The harvest was lost" required /></x-field>
                <x-field label="Installments from today" name="new_tenor" required :hint="\App\Support\LoanPeriods::name($unit).', at most '.$longest" :error="$errors->first('new_tenor')"><x-form.input type="number" id="new_tenor" name="new_tenor" min="1" max="{{ $longest }}" value="{{ old('new_tenor', $loan->tenor) }}" required /></x-field>
                <x-field label="Interest rate (% {{ \App\Models\LoanProduct::RATE_PERIODS[$loan->rate_frequency] ?? 'per month' }})" name="new_interest_rate" required :hint="'At most '.$highestRate.'%, as agreed before or on the product'" :error="$errors->first('new_interest_rate')"><x-form.input type="number" id="new_interest_rate" name="new_interest_rate" min="0" max="{{ $highestRate }}" step="any" value="{{ old('new_interest_rate', (float) $loan->interest_rate) }}" required /></x-field>
                <div x-show="type === 'repayment_holiday'" x-cloak><x-field label="Installments with nothing to pay" name="holiday_installments" required hint="Their interest is collected after them" :error="$errors->first('holiday_installments')"><x-form.input type="number" id="holiday_installments" name="holiday_installments" min="1" value="{{ old('holiday_installments') }}" ::required="type === 'repayment_holiday'" ::disabled="type !== 'repayment_holiday'" /></x-field></div>
                <x-field label="Fee for the change (TZS)" name="fee" hint="Paid with the first new installment" :error="$errors->first('fee')"><x-form.input type="number" id="fee" name="fee" min="0" step="any" x-model="fee" /></x-field>
            </div>
        </x-section>
        <x-section icon="ph-hand-heart" title="Forgive a part" subtitle="Leave empty to carry everything into the new installments">
            <div class="grid sm:grid-cols-3 gap-4">
                <x-field label="Principal (TZS)" name="arrears_forgiven" :error="$errors->first('arrears_forgiven')"><x-form.input type="number" id="arrears_forgiven" name="arrears_forgiven" min="0" step="any" x-model="off.principal" /></x-field>
                <x-field label="Interest (TZS)" name="interest_forgiven" :hint="'At most '.number_format($interest)" :error="$errors->first('interest_forgiven')"><x-form.input type="number" id="interest_forgiven" name="interest_forgiven" min="0" max="{{ $interest }}" step="any" x-model="off.interest" /></x-field>
                <x-field label="Fees and late charges (TZS)" name="charges_forgiven" :hint="'At most '.number_format($charges)" :error="$errors->first('charges_forgiven')"><x-form.input type="number" id="charges_forgiven" name="charges_forgiven" min="0" max="{{ $charges }}" step="any" x-model="off.charges" /></x-field>
            </div>
        </x-section>
    </div>
    <x-section icon="ph-scales" title="What the new terms start with">
        <dl class="text-sm divide-y divide-[#EDF0F9]">
            @foreach(['Principal' => $start['principal'], 'Interest not paid' => $interest, 'Fees not paid' => $owed['fees'], 'Late charges' => $owed['penalty']] as $label => $amount)<div class="flex justify-between gap-3 py-2"><dt>{{ $label }}</dt><dd class="tabular-nums font-medium">{{ number_format($amount) }}</dd></div>@endforeach
            @if($owed['interest'] < 0)<div class="flex justify-between gap-3 py-2"><dt>Interest paid ahead, taken off</dt><dd class="tabular-nums font-medium">{{ number_format(-$owed['interest']) }}</dd></div>@endif
            <div class="flex justify-between gap-3 py-2"><dt>Forgiven</dt><dd class="tabular-nums font-medium" x-text="'- ' + money(forgiven)"></dd></div>
            <div class="flex justify-between gap-3 py-2"><dt>Fee for the change</dt><dd class="tabular-nums font-medium" x-text="money(Number(fee) || 0)"></dd></div>
            <div class="flex justify-between gap-3 py-3 text-base font-semibold"><dt>TZS</dt><dd class="tabular-nums" x-text="money(left)"></dd></div>
        </dl>
        <p class="text-sm text-gray-600 mb-4">New interest is added to this. The loan stays in the class {{ app(\App\Services\LoanClasses::class)->afterNewTerms($loan) }} or below it until four new installments in a row are paid.</p>
        <button type="submit" class="kade-btn kade-btn-primary w-full justify-center"><i class="ph ph-check"></i> Give new terms</button>
    </x-section>
</form>
@endif

@if($loan->restructures->isNotEmpty())
<div class="mt-4"><x-data-card title="Earlier changes" :count="$loan->restructures->count()"><table class="kade-table">
    <thead><tr><th>Date</th><th>Installments</th><th>Rate</th><th class="text-right">Carried over</th><th class="text-right">Forgiven</th><th>Reason</th></tr></thead>
    <tbody>@foreach($loan->restructures as $change)<tr><td>{{ $change->approved_at?->format('d M Y') }}</td><td>{{ $change->old_tenor }} to {{ $change->new_tenor }}</td><td>{{ (float) $change->old_interest_rate }}% to {{ (float) $change->new_interest_rate }}%</td><td class="text-right tabular-nums">{{ number_format($change->interest_carried + $change->charges_carried) }}</td><td class="text-right tabular-nums">{{ number_format($change->arrears_forgiven + $change->interest_forgiven + $change->charges_forgiven) }}</td><td>{{ $change->reason }}</td></tr>@endforeach</tbody>
</table></x-data-card></div>
@endif
@endsection
