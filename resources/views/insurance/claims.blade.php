@extends('layouts.app')

@section('title', 'Insurance Claims - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $badges = ['Submitted' => 'amber', 'Approved' => 'blue', 'Paid' => 'green', 'Rejected' => 'red'];
    $canManage = auth()->user()->can('insurance.manage');
    $wanted = request()->integer('loan');
@endphp
@include('partials.module-tabs', ['module' => 'insurance'])

<x-page-head title="Claims" subtitle="When something happens to a borrower, the cover pays the loan">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newClaim')"><i class="ph ph-plus"></i> New claim</button></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Waiting for an answer" :value="number_format($counts->get('Submitted', 0))" hint2="Sent to the insurer" />
    <x-stat-card icon="ph-check-circle" label="Approved, not paid" :value="number_format($counts->get('Approved', 0))" hint2="Money still to come" />
    <x-stat-card icon="ph-money-wavy" label="Paid" :value="number_format($counts->get('Paid', 0))" :hint2="Money::short($paid).' in all'" />
    <x-stat-card icon="ph-x-circle" label="Rejected" :value="number_format($counts->get('Rejected', 0))" hint2="The insurer said no" />
</div>

<div class="flex gap-2 mb-4 overflow-x-auto pb-1">
    @foreach([null => 'All', 'Submitted' => 'Waiting', 'Approved' => 'Approved', 'Paid' => 'Paid', 'Rejected' => 'Rejected'] as $value => $label)
        <a href="{{ route('insurance.claims', array_filter(['status' => $value])) }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ (string) $status === (string) $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</div>

<section class="card">
    <x-list-tools :rows="$claims" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Claim</th><th>Borrower</th><th>What happened</th><th>Insurer</th><th class="text-right">Claimed</th><th class="text-right">Paid</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($claims as $claim)
                    <tr>
                        <td class="font-medium"><a href="{{ route('insurance.claims.show', $claim) }}" class="hover:underline">{{ $claim->claim_no }}</a></td>
                        <td><x-person :of="$claim->loan?->client" :sub="$claim->loan?->loan_no" :href="$claim->loan ? route('loans.show', $claim->loan) : null" /></td>
                        <td>{{ $claim->event }}<span class="block text-xs text-gray-600">{{ $claim->event_date?->format('d M Y') }}</span></td>
                        <td>{{ $claim->insurer?->name ?? 'Own cover' }}</td>
                        <td class="text-right tabular-nums">{{ number_format($claim->amount_claimed) }}</td>
                        <td class="text-right tabular-nums font-semibold">{{ $claim->status === 'Paid' ? number_format($claim->amount_paid) : '' }}</td>
                        <td><span class="badge badge-{{ $badges[$claim->status] ?? 'gray' }}">{{ $claim->step() }}</span>@if($claim->status === 'Submitted' && $claim->missing())<span class="block text-xs text-gray-600 mt-1">{{ count($claim->missing()) }} {{ Str::plural('paper', count($claim->missing())) }} missing</span>@elseif($claim->isQuiet())<span class="block text-xs text-red-700 mt-1">No word since {{ $claim->lastWord()->format('d M') }}</span>@endif
                            @if($claim->decision_note)<span class="block text-xs text-gray-600 !whitespace-normal max-w-48 mt-1">{{ $claim->decision_note }}</span>@endif</td>
                        <td>
                            <div class="flex justify-end gap-2"><a href="{{ route('insurance.claims.show', $claim) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a>
                                @if($canManage && $claim->status === 'Submitted' && (! $claim->insurer_id || $claim->sent_on))
                                    <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="openModal('decide{{ $claim->id }}')">Answer</button>
                                @elseif($canManage && $claim->status === 'Approved')
                                    <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="openModal('settle{{ $claim->id }}')">Pay the loan</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="ph-umbrella" title="No claims here" subtitle="Start one for an open loan that has an insurance fee." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($claims->hasPages())<div class="px-5 py-4">{{ $claims->links() }}</div>@endif
</section>

@if($canManage)
    @foreach($claims->where('status', 'Submitted') as $claim)
        <x-modal id="decide{{ $claim->id }}" icon="ph-gavel" title="Answer {{ $claim->claim_no }}" subtitle="{{ $claim->loan?->client?->full_name }}, {{ Str::lower($claim->event) }}">
            <form method="POST" action="{{ route('insurance.claims.decide', $claim) }}" class="space-y-4">
                @csrf
                @if($claim->details)<p class="text-sm">{{ $claim->details }}</p>@endif
                <div><label class="form-label" for="status{{ $claim->id }}">Answer <span class="req">*</span></label><x-form.select id="status{{ $claim->id }}" name="status" required><option value="Approved">Approve</option><option value="Rejected">Reject</option></x-form.select></div>
                <div><label class="form-label" for="note{{ $claim->id }}">Note (needed when rejecting)</label><x-form.textarea id="note{{ $claim->id }}" name="decision_note" rows="2"></x-form.textarea></div>
                <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('decide{{ $claim->id }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save answer</button></div>
            </form>
        </x-modal>
    @endforeach
    @foreach($claims->where('status', 'Approved') as $claim)
        <x-modal id="settle{{ $claim->id }}" icon="ph-money-wavy" title="Pay {{ $claim->claim_no }}" subtitle="{{ $claim->loan?->client?->full_name }}, {{ $claim->loan?->loan_no }}">
            <form method="POST" action="{{ route('insurance.claims.settle', $claim) }}" class="space-y-4">
                @csrf
                @if($claim->insurer)
                    <p class="text-sm text-gray-600">Record what {{ $claim->insurer->name }} paid. It goes to the loan first; anything above what is owed is kept for the family.</p>
                    <div><label class="form-label" for="paid{{ $claim->id }}">Amount received (TZS) <span class="req">*</span></label><x-form.input type="number" id="paid{{ $claim->id }}" name="amount_paid" min="1" value="{{ (int) $claim->amount_claimed }}" required /></div>
                    <div><label class="form-label" for="method{{ $claim->id }}">Received in <span class="req">*</span></label><x-form.select id="method{{ $claim->id }}" name="payment_method" required><option value="Bank">Bank</option><option value="Cash">Cash</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
                @else
                    <p class="text-sm text-gray-600">This loan has no insurer, so the institution carries the loss itself. Everything still owed is cleared and booked as an insurance claim cost.</p>
                @endif
                <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('settle{{ $claim->id }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Pay the loan</button></div>
            </form>
        </x-modal>
    @endforeach
@endif

<x-modal id="newClaim" icon="ph-umbrella" title="New claim" subtitle="The amount is what the borrower still owes today">
    <form method="POST" action="{{ route('insurance.claims.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="loan_id">Loan <span class="req">*</span></label>
            <x-form.select id="loan_id" name="loan_id" required><option value="">Choose an insured loan</option>@foreach($loans as $loan)<option value="{{ $loan->id }}" @selected(old('loan_id', $wanted) == $loan->id)>{{ $loan->loan_no }}, {{ $loan->client?->full_name }}</option>@endforeach</x-form.select></div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="form-label" for="event">What happened <span class="req">*</span></label><x-form.select id="event" name="event" required>@foreach(\App\Models\InsuranceClaim::EVENTS as $event)<option value="{{ $event }}" @selected(old('event') === $event)>{{ $event }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="event_date">When <span class="req">*</span></label><x-form.input type="date" id="event_date" name="event_date" max="{{ today()->toDateString() }}" value="{{ old('event_date') }}" required /></div>
        </div>
        <div><label class="form-label" for="details">Details</label><x-form.textarea id="details" name="details" rows="3">{{ old('details') }}</x-form.textarea></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('newClaim')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Start the claim</button></div>
    </form>
</x-modal>
@if($wanted || $errors->hasAny(['loan_id', 'event', 'event_date']))
    @push('scripts')<script>document.addEventListener('DOMContentLoaded', () => openModal('newClaim'));</script>@endpush
@endif
@endsection
