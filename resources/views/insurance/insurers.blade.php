@extends('layouts.app')

@section('title', 'Insurers - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $owed = $insurers->mapWithKeys(fn ($insurer) => [$insurer->id => round((float) $insurer->loans_sum_insurance_premium - (float) $insurer->returned_sum_premium_part - (float) $insurer->payments_sum_amount, 2)]);
    $blank = ['url' => route('insurance.insurers.store'), 'id' => '', 'name' => '', 'policy_no' => '', 'covers' => '', 'commission_pct' => '0', 'contact_person' => '', 'phone' => '', 'email' => '', 'is_active' => '1'];
@endphp
@include('partials.module-tabs', ['module' => 'insurance'])

<div x-data="{ insurer: @js($blank), pay: {}, edit(insurer) { this.insurer = { ...@js($blank), ...insurer }; openModal('insurerForm'); }, open(row) { this.pay = row; openModal('payInsurer'); } }">
    <x-page-head title="Insurers and premiums" subtitle="Who carries the cover, and the premiums owed to them">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" @click="edit({})"><i class="ph ph-plus"></i> Add insurer</button></x-slot:actions>
    </x-page-head>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-buildings" label="Insurers" :value="number_format($insurers->where('is_active', true)->count())" hint2="In use now" />
        <x-stat-card icon="ph-receipt" label="Premiums collected" :value="Money::short($insurers->sum('loans_sum_insurance_premium'))" hint2="After commission" />
        <x-stat-card icon="ph-hand-deposit" label="Paid to insurers" :value="Money::short($insurers->sum('payments_sum_amount'))" hint2="Since the start" />
        <x-stat-card icon="ph-clock" label="Still owed" :value="Money::short($owed->sum())" hint2="Fees taken, not handed over" />
    </div>

    <section class="card mb-4">
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Insurer</th><th>Covers</th><th class="text-right">Commission</th><th class="text-right">Loans</th><th class="text-right">Claims</th><th class="text-right">Premiums</th><th class="text-right">Owed</th><th></th></tr></thead>
                <tbody>
                    @forelse($insurers as $insurer)
                        <tr>
                            <td><span class="font-medium">{{ $insurer->name }}</span> @unless($insurer->is_active)<span class="badge badge-gray">Not in use</span>@endunless
                                <span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$insurer->policy_no, $insurer->contact_person, $insurer->phone])) }}</span></td>
                            <td class="!whitespace-normal min-w-40">{{ $insurer->covers }}</td>
                            <td class="text-right tabular-nums">{{ (float) $insurer->commission_pct }}%</td>
                            <td class="text-right tabular-nums">{{ number_format($insurer->loans_count) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($insurer->claims_count) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((float) $insurer->loans_sum_insurance_premium) }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($owed[$insurer->id]) }}</td>
                            <td>
                                <div class="flex justify-end gap-1.5">
                                    @if($owed[$insurer->id] > 0)
                                        <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="open(@js(['url' => route('insurance.insurers.pay', $insurer), 'name' => $insurer->name, 'amount' => $owed[$insurer->id]]))">Pay</button>
                                    @endif
                                    <button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $insurer->name }}"
                                            @click="edit(@js(['url' => route('insurance.insurers.update', $insurer), 'is_active' => $insurer->is_active ? '1' : '0'] + array_map('strval', $insurer->only(['id', 'name', 'policy_no', 'covers', 'commission_pct', 'contact_person', 'phone', 'email']))))"><i class="ph ph-pencil-simple"></i></button>
                                    <x-record-actions kind="insurer" :record="$insurer" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-empty icon="ph-buildings" title="No insurer yet" subtitle="Without one, insurance fees are the institution's own income and it carries the losses itself." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Premiums paid</h2></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Date</th><th>Insurer</th><th>Paid from</th><th>Reference</th><th class="text-right">Amount (TZS)</th></tr></thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr><td>{{ $payment->paid_on?->format('d M Y') }}</td><td class="font-medium">{{ $payment->insurer?->name }}</td><td>{{ str_replace('_', ' ', $payment->payment_method) }}</td><td>{{ $payment->reference }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($payment->amount) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center py-8 text-gray-600">No premiums paid yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-modal id="insurerForm" icon="ph-buildings" title="Insurer" size="lg">
        <form method="POST" :action="insurer.url" class="space-y-4">
            @csrf
            <template x-if="insurer.id"><input type="hidden" name="_method" value="PUT"></template>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="form-label" for="i_name">Name <span class="req">*</span></label><x-form.input id="i_name" name="name" x-model="insurer.name" required /></div>
                <div><label class="form-label" for="i_policy">Policy number</label><x-form.input id="i_policy" name="policy_no" x-model="insurer.policy_no" /></div>
                <div><label class="form-label" for="i_commission">Commission kept by you (%) <span class="req">*</span></label><x-form.input type="number" id="i_commission" name="commission_pct" step="0.01" min="0" max="100" x-model="insurer.commission_pct" required /></div>
                <div class="sm:col-span-2"><label class="form-label" for="i_covers">What it covers</label><x-form.input id="i_covers" name="covers" x-model="insurer.covers" placeholder="Death and permanent disability" /></div>
                <div><label class="form-label" for="i_contact">Contact person</label><x-form.input id="i_contact" name="contact_person" x-model="insurer.contact_person" /></div>
                <div><label class="form-label" for="i_phone">Phone</label><x-form.input id="i_phone" name="phone" x-model="insurer.phone" /></div>
                <div><label class="form-label" for="i_email">Email</label><x-form.input type="email" id="i_email" name="email" x-model="insurer.email" /></div>
                <div><label class="form-label" for="i_active">In use?</label><x-form.select id="i_active" name="is_active" x-model="insurer.is_active"><option value="1">Yes</option><option value="0">No</option></x-form.select></div>
            </div>
            <p class="text-sm text-gray-600">Choose this insurer on a loan product. Loans paid out after that send their fee here, less your commission.</p>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('insurerForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save insurer</button></div>
        </form>
    </x-modal>

    <x-modal id="payInsurer" icon="ph-hand-deposit" title="Pay premiums">
        <form method="POST" :action="pay.url" class="space-y-4">
            @csrf
            <p class="text-sm">To <strong x-text="pay.name"></strong></p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="form-label" for="p_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="p_amount" name="amount" step="0.01" min="1" ::max="pay.amount" ::value="pay.amount" required /></div>
                <div><label class="form-label" for="p_date">Date <span class="req">*</span></label><x-form.input type="date" id="p_date" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
                <div><label class="form-label" for="p_method">Paid from <span class="req">*</span></label><x-form.select id="p_method" name="payment_method" required><option value="Bank">Bank</option><option value="Cash">Cash</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
                <div><label class="form-label" for="p_reference">Reference</label><x-form.input id="p_reference" name="reference" /></div>
            </div>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('payInsurer')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Pay premiums</button></div>
        </form>
    </x-modal>
</div>
@endsection
