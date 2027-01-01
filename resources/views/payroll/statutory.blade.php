@extends('layouts.app')

@section('title', 'Statutory Returns - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $sums = collect($columns)->map(fn ($label, $category) => $rows->sum(fn ($row) => $row['amounts']->get($category, 0)));
    $label = \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('F Y');
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])

<x-page-head title="Statutory returns" subtitle="What was kept back or is owed for the month, and who gets it" />

<form method="GET" class="card p-4 mb-4 flex flex-wrap items-end gap-3 no-print">
    <div class="w-48"><label class="form-label" for="month">Month</label><x-form.input type="month" id="month" name="month" value="{{ $month }}" /></div>
    <button type="submit" class="kade-btn kade-btn-primary">Show</button>
</form>

<div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-users-three" label="Employees" :value="number_format($rows->count())" :hint2="$label" />
    @foreach($bodies as $key => [$body, $parts])
        @php $left = array_sum(array_intersect_key($due, array_flip($parts))); $total = $sums->only($parts)->sum(); @endphp
        <x-stat-card icon="{{ ['ph-bank', 'ph-shield-check', 'ph-first-aid-kit', 'ph-graduation-cap', 'ph-handshake'][$loop->index] }}" :label="$body" :value="Money::short($total)" :hint2="$total == 0 ? 'Nothing due' : ($left > 0 ? 'TZS '.number_format($left).' by '.$dueOn[$key]->format('d M Y') : 'Paid')" />
    @endforeach
</div>

@if(array_sum($due) > 0 || $payments->isNotEmpty())
<section class="card mb-4 no-print">
    <div class="card-header"><h2 class="font-semibold">Payments for {{ $label }}</h2>
        @if(array_sum($due) > 0)<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('payStatutory')"><i class="ph ph-hand-coins"></i> Record payment</button>@endif
    </div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Date</th><th>Paid to</th><th>Reference</th><th>From</th><th class="text-right">Amount (TZS)</th><th></th></tr></thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr><td>{{ $payment->paid_on->format('d M Y') }}</td><td>{{ $bodies[$payment->body][0] }}</td><td>{{ $payment->reference_no ?? '—' }}</td><td>{{ str_replace('_', ' ', $payment->payment_method) }}</td><td class="text-right tabular-nums font-semibold {{ $payment->reversed_at ? 'line-through text-gray-500' : '' }}">{{ number_format($payment->amount) }}</td>
                        <td class="text-right">@if($payment->reversed_at)<span class="badge badge-gray" title="{{ $payment->reversal_reason }}">Reversed</span>@else<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('undoStatutory', @js(route('payroll.statutory.reverse', $payment)), @js($bodies[$payment->body][0].', TZS '.number_format($payment->amount)))">Reverse</button>@endif</td></tr>
                @empty
                    <tr><td colspan="6" class="text-center py-6 text-gray-600">Nothing paid yet for this month.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<x-modal id="payStatutory" icon="ph-hand-coins" title="Record payment" subtitle="The whole amount due for {{ $label }}">
    <form method="POST" action="{{ route('payroll.statutory.pay') }}" class="space-y-4">
        @csrf <input type="hidden" name="month" value="{{ $month }}">
        <x-field label="Paid to" name="body" required><x-form.select id="body" name="body" required>
            @foreach($bodies as $key => [$body, $parts])
                @php $left = array_sum(array_intersect_key($due, array_flip($parts))); @endphp
                @if($left > 0)<option value="{{ $key }}">{{ $body }}, TZS {{ number_format($left) }}</option>@endif
            @endforeach
        </x-form.select></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Date" name="paid_on" required><x-form.input type="date" id="paid_on" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
            <x-field label="Paid from" name="payment_method" required><x-form.select id="payment_method" name="payment_method"><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option></x-form.select></x-field>
        </div>
        <x-field label="Control number or receipt" name="reference_no"><x-form.input id="reference_no" name="reference_no" maxlength="100" /></x-field>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('payStatutory')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Record payment</button></div>
    </form>
</x-modal>
@endif

@if($rows->isNotEmpty())
<section class="card mb-4 no-print">
    <div class="card-header"><div><h2 class="font-semibold">Lists for the returns</h2><p class="text-sm text-gray-600">One line for each employee, to open in Excel. Each body has its own form, so copy the columns it asks for.</p></div></div>
    <div class="card-body flex flex-wrap gap-2">@foreach($bodies as $key => [$body, $parts])@if($sums->only($parts)->sum() > 0 || $key === 'tra')<a href="{{ route('payroll.statutory.file', ['body' => $key, 'month' => $month]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> {{ $body }}</a>@endif @endforeach</div>
</section>
@endif
<x-reason-form id="undoStatutory" title="Reverse the payment" />

<x-statement title="Statutory returns" :period="$label">
    <table class="invoice-lines">
        <thead><tr><th>Employee</th><th class="num">Gross pay</th>@foreach($columns as $column)<th class="num">{{ $column }}</th>@endforeach<th class="num">Total</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ trim(($row['employee']?->first_name ?? '').' '.($row['employee']?->last_name ?? '')) ?: $row['employee']?->emp_no }}</td>
                    <td class="num">{{ number_format($row['gross']) }}</td>
                    @foreach($columns as $category => $column)<td class="num">{{ number_format($row['amounts']->get($category, 0)) }}</td>@endforeach
                    <td class="num font-medium">{{ number_format($row['amounts']->only(array_keys($columns))->sum()) }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 3 }}"><x-empty icon="ph-file-text" title="No approved salaries for {{ $label }}" subtitle="Process and approve the payroll of this month first." /></td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
            <tfoot><tr class="is-grand"><td>Total</td><td class="num">{{ number_format($rows->sum('gross')) }}</td>@foreach($sums as $sum)<td class="num">{{ number_format($sum) }}</td>@endforeach<td class="num">{{ number_format($sums->sum()) }}</td></tr></tfoot>
        @endif
    </table>
    <x-slot:footer>The employee shares were kept back from salaries; the employer shares are a cost on top. Record the payment above once it is made. PAYE and SDL are paid by the 7th of the month after, NSSF and WCF by its last day.</x-slot:footer>
</x-statement>
@endsection
