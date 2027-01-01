@extends('layouts.app')

@section('title', 'Report a claim - FedhaDesk')

@section('content')
<x-page-head title="Report a claim" :subtitle="$policy ? $policy->policy_no.', '.e($policy->customer->name) : 'First find the policy'" :backUrl="$policy ? route('ins.policies.show', $policy) : route('ins.claims.index')" />
@if(! $policy)
    <section class="card">
        <form data-manual method="GET" class="p-4 grid sm:grid-cols-[1fr_auto] gap-3"><x-form.input name="search" icon="ph-magnifying-glass" value="{{ $search }}" placeholder="Policy number, customer, phone or registration number" aria-label="Search" required autofocus /><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-magnifying-glass"></i> Find</button></form>
        @if($search !== '')
            <div class="divide-y divide-gray-100 border-t border-gray-100">@forelse($found as $row)
                <a href="{{ route('ins.claims.create', ['policy' => $row->id]) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium text-sm">{{ $row->policy_no }}, {{ $row->customer->name }}</span><span class="block text-xs text-gray-600">{{ $row->product->name }}, {{ $row->starts_on->format('d M Y') }} to {{ $row->ends_on->format('d M Y') }}</span></span><span class="badge badge-{{ $row->tone() }}">{{ $row->stage() }}</span></a>
            @empty<x-empty icon="ph-magnifying-glass" title="No policy found" />@endforelse</div>
        @endif
    </section>
@else
    @php $overdue = $policy->overdueOn(today()->toDateString()); @endphp
    @if($overdue > 0)<div class="notice notice-warning mb-4"><span><strong>TZS {{ number_format($overdue) }} of premium is late on this policy.</strong></span></div>@endif
    @if($report)<div class="notice notice-info mb-4"><span><strong>The customer wrote this on their page on {{ $report->created_at->format('d M Y H:i') }}.</strong> Check it and correct what is wrong before you register it.</span></div>@endif
    <form method="POST" action="{{ route('ins.claims.store', $policy) }}">@csrf @if($report)<input type="hidden" name="report_id" value="{{ $report->id }}">@endif
        <x-section icon="ph-first-aid-kit" title="The loss" subtitle="Cover runs from {{ $policy->starts_on->format('d M Y') }} to {{ ($policy->cancelled_on?->copy()->subDay() ?? $policy->ends_on)->format('d M Y') }}">
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <x-field label="What was lost or damaged" name="item_id" :error="$errors->first('item_id')"><x-form.select id="item_id" name="item_id"><option value="">The whole policy</option>@foreach($policy->items as $item)<option value="{{ $item->id }}" @selected((int) old('item_id', $report?->item_id ?? ($policy->items->count() === 1 ? $item->id : 0)) === $item->id)>{{ $item->description }} {{ $item->identifier }}, TZS {{ number_format($item->sum_insured) }}</option>@endforeach</x-form.select></x-field>
                <x-field label="Date of loss" name="loss_on" required :error="$errors->first('loss_on')"><x-form.input type="date" id="loss_on" name="loss_on" min="{{ $policy->starts_on->toDateString() }}" max="{{ today()->toDateString() }}" :value="old('loss_on', $report?->loss_on->toDateString())" required /></x-field>
                <x-field label="Date reported" name="notified_on" required :error="$errors->first('notified_on')"><x-form.input type="date" id="notified_on" name="notified_on" max="{{ today()->toDateString() }}" :value="old('notified_on', ($report?->created_at ?? today())->toDateString())" required /></x-field>
                <x-field label="Cause" name="cause" required :error="$errors->first('cause')"><x-form.input id="cause" name="cause" :value="old('cause', $report?->cause)" placeholder="Collision, fire, theft, illness" required /></x-field>
                <x-field label="Where it happened" name="place" :error="$errors->first('place')"><x-form.input id="place" name="place" :value="old('place', $report?->place)" /></x-field>
                <x-field label="First estimate of the loss (TZS)" name="estimate" required :error="$errors->first('estimate')" hint="This amount is set aside until the assessor reports"><x-form.input type="number" id="estimate" name="estimate" min="1" step="0.01" :value="old('estimate', $report ? (float) $report->estimate : null)" required /></x-field>
                <x-field label="Claimant" name="claimant_name" required :error="$errors->first('claimant_name')"><x-form.input id="claimant_name" name="claimant_name" :value="old('claimant_name', $policy->product->isLife() ? '' : $policy->customer->name)" required /></x-field>
                <x-field label="Claimant's phone" name="claimant_phone" :error="$errors->first('claimant_phone')"><x-form.input type="tel" id="claimant_phone" name="claimant_phone" :value="old('claimant_phone', $policy->product->isLife() ? '' : $policy->customer->phone)" /></x-field>
                <div class="sm:col-span-2 lg:col-span-3"><x-field label="What happened" name="description" :error="$errors->first('description')"><x-form.textarea id="description" name="description" rows="4" maxlength="3000">{{ old('description', $report?->description) }}</x-form.textarea></x-field></div>
            </div>
        </x-section>
        @error('claim')<p class="form-error mt-3">{{ $message }}</p>@enderror
        <div class="flex justify-end gap-3 mt-4"><a href="{{ route('ins.policies.show', $policy) }}" class="kade-btn kade-btn-outline">Cancel</a><button type="submit" class="kade-btn kade-btn-primary">Register claim</button></div>
    </form>
@endif
@endsection
