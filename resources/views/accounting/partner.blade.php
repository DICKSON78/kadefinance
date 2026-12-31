@extends('layouts.app')

@section('title', $partner->name.' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $signed = fn (float $amount): string => ($amount < 0 ? '-' : '').number_format(abs($amount));
@endphp
<x-page-head :title="$partner->name" :subtitle="implode(', ', array_filter([$partner->contact_person, $partner->phone, $partner->email])) ?: 'Lending partner'" :backUrl="route('accounting.partners')">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('edit')"><i class="ph ph-pencil-simple"></i> Edit</button>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('pay')"><i class="ph ph-money-wavy"></i> Record money</button>
    </x-slot:actions>
</x-page-head>
<x-hero :title="$partner->name" over="Lending partner" :status="$partner->is_active ? 'Active' : 'Inactive'" :tone="$partner->is_active ? 'green' : 'gray'" :facts="[['ph-user', $partner->contact_person], ['ph-phone', $partner->phone], ['ph-envelope-simple', $partner->email]]" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Its part of a loan" :value="(float) $partner->share_percent.'%'" :hint2="'Keeps '.(float) $partner->interest_percent.'% of its interest'" />
    <x-stat-card icon="ph-users-three" label="With borrowers" :value="Money::short($outstanding)" hint2="Their part, still lent" />
    <x-stat-card icon="ph-scales" :label="$balance < 0 ? 'It owes us' : 'We owe it'" :value="Money::short(abs($balance))" hint2="As of today" />
    <x-stat-card icon="ph-chart-line-up" label="Earned in this time" :value="Money::short($rows->sum('interest') + $rows->sum('fees'))" hint2="Their part of interest and fees" />
</div>

<form method="GET" class="flex flex-wrap items-end gap-3 mb-4 no-print">
    <div class="w-44"><x-field label="From" name="from"><x-form.input type="date" id="from" name="from" value="{{ $from->toDateString() }}" /></x-field></div>
    <div class="w-44"><x-field label="To" name="to"><x-form.input type="date" id="to" name="to" value="{{ $to->toDateString() }}" /></x-field></div>
    <button type="submit" class="kade-btn kade-btn-outline">Show</button>
</form>

<x-statement :title="'Statement for '.$partner->name" :period="$from->format('d M Y').' to '.$to->format('d M Y')">
    <x-slot:actions><a href="{{ route('accounting.partners.show', [$partner, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'csv' => 1]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> Excel (CSV)</a></x-slot:actions>
    <table class="invoice-lines [&_td]:whitespace-nowrap">
        <thead><tr><th>Date</th><th>What</th><th>Loan</th><th class="num">Principal</th><th class="num">Interest</th><th class="num">Fees</th><th class="num">Balance</th></tr></thead>
        <tbody>
            <tr><td>{{ $from->format('d M Y') }}</td><td colspan="5">Opening balance</td><td class="num">{{ $signed($opening) }}</td></tr>
            @php $running = $opening; @endphp
            @foreach($rows as $row)
                @php $running = round($running + $row['amount'], 2); @endphp
                <tr><td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td><td>{{ $row['what'] }}</td><td>@if($row['loan'])<a href="{{ route('loans.show', $row['loan']->id) }}" class="text-[#4E5186] hover:underline">{{ $row['loan']->loan_no }}</a>@endif</td>
                    <td class="num">{{ $signed($row['principal']) }}</td><td class="num">{{ $signed($row['interest']) }}</td><td class="num">{{ $signed($row['fees']) }}</td><td class="num">{{ $signed($running) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td colspan="6">{{ $running < 0 ? 'Owed by the partner' : 'Owed to the partner' }}</td><td class="num">{{ number_format(abs($running)) }}</td></tr></tfoot>
    </table>
</x-statement>

@if((float) $partner->cover_pct > 0 || $claims->isNotEmpty())
<section class="card mt-4 no-print">
    <div class="card-header"><div><h2 class="font-semibold">Losses it carries</h2><p class="text-sm text-gray-600">{{ (float) $partner->cover_pct }}% of what we lent with it, from {{ $partner->cover_days }} {{ Str::plural('day', $partner->cover_days) }} late. TZS {{ number_format($coverLeft) }} is left.</p></div></div>
    @if($claimable->isNotEmpty())<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Can be claimed</th><th>Borrower</th><th class="text-right">Days late</th><th class="text-right">Our principal</th><th></th></tr></thead><tbody>
        @foreach($claimable as $row)<tr><td><a href="{{ route('loans.show', $row['loan']) }}" class="font-medium hover:underline">{{ $row['loan']->loan_no }}</a></td><td><x-person :of="$row['loan']->client" /></td><td class="text-right tabular-nums">{{ $row['days'] }}</td><td class="text-right tabular-nums">{{ number_format($row['ours']) }}</td><td class="text-right">@if($coverLeft > 0)<form method="POST" action="{{ route('accounting.partners.claim', [$partner, $row['loan']]) }}" data-confirm="Claim TZS {{ number_format(min($row['ours'], $coverLeft)) }} from {{ $partner->name }}?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Claim {{ number_format(min($row['ours'], $coverLeft)) }}</button></form>@endif</td></tr>@endforeach
    </tbody></table></div>@endif
    @if($claims->isNotEmpty())<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Claimed</th><th>Loan</th><th class="text-right">Amount</th><th></th></tr></thead><tbody>
        @foreach($claims as $claim)<tr><td>{{ $claim->claimed_on->format('d M Y') }}</td><td><a href="{{ route('loans.show', $claim->loan_id) }}" class="font-medium hover:underline">{{ $claim->loan?->loan_no }}</a></td><td class="text-right tabular-nums">{{ number_format($claim->amount) }}</td><td><span class="badge badge-{{ ['Held' => 'amber', 'Used' => 'red', 'Returned' => 'green'][$claim->status] }}">{{ ['Held' => 'Held', 'Used' => 'Used for the loss', 'Returned' => 'Given back'][$claim->status] }}</span></td></tr>@endforeach
    </tbody></table></div>@endif
    @if($claims->isEmpty() && $claimable->isEmpty())<p class="p-5 text-sm text-gray-600">No loan is late enough to claim.</p>@endif
</section>
@endif

@if($payments->isNotEmpty())
<section class="card mt-4 no-print">
    <div class="card-header"><h2 class="font-semibold">Money received and paid</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Date</th><th>What</th><th>Through</th><th>Reference</th><th class="text-right">Amount</th><th></th></tr></thead>
        <tbody>@foreach($payments as $payment)
            <tr><td>{{ $payment->paid_on->format('d M Y') }}</td><td>{{ $payment->direction === 'in' ? 'Received' : 'Paid' }}</td><td>{{ str_replace('_', ' ', $payment->payment_method) }}</td><td>{{ $payment->reference ?? '—' }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($payment->amount) }}</td>
                <td class="text-right">@if($payment->reversed_at)<span class="badge badge-red" title="{{ $payment->reversal_reason }}">Reversed</span>@else<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#undo form').action = @js(route('accounting.partners.reverse', $payment)); openModal('undo')">Reverse</button>@endif</td></tr>
        @endforeach</tbody>
    </table></div>
</section>
<x-modal id="undo" icon="ph-arrow-counter-clockwise" title="Reverse"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Reason" name="u_reason" required><x-form.input id="u_reason" name="reason" maxlength="255" required /></x-field>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('undo')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Reverse</button></div></form></x-modal>
@endif

<x-modal id="pay" icon="ph-money-wavy" title="Record money"><form method="POST" action="{{ route('accounting.partners.pay', $partner) }}" class="space-y-4">@csrf
    <x-field label="What happened" name="direction" required><x-form.select id="direction" name="direction" required><option value="out" @disabled($balance <= 0) @selected($balance > 0)>We paid the partner{{ $balance > 0 ? ', up to TZS '.number_format($balance, 2) : '' }}</option><option value="in" @selected($balance <= 0)>The partner sent us money</option></x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="0.01" required /></x-field>
        <x-field label="Date" name="paid_on" required><x-form.input type="date" id="paid_on" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Through" name="payment_method" required><x-form.select id="payment_method" name="payment_method" required><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option></x-form.select></x-field>
        <x-field label="Reference" name="reference"><x-form.input id="reference" name="reference" maxlength="100" /></x-field>
    </div>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('pay')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div></form></x-modal>
<x-modal id="edit" icon="ph-pencil-simple" title="Edit partner" subtitle="New terms are for new loans only"><form method="POST" action="{{ route('accounting.partners.update', $partner) }}" class="space-y-4">@csrf @method('PUT') @include('accounting._partner_fields', ['partner' => $partner])
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($partner->is_active)> New loans can be shared with it</label>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('edit')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div></form></x-modal>
@endsection
