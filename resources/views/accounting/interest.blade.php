@extends('layouts.app')

@section('title', 'Interest earned - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Interest earned" subtitle="What the loans have earned up to today and nobody has paid yet" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Earned, not received" :value="Money::short($rows->sum('due'))" hint2="Borrowers owe it already" />
    <x-stat-card icon="ph-pause-circle" label="In suspense" :value="Money::short($rows->sum('suspended'))" hint2="Loans too late to count on" />
    <x-stat-card icon="ph-fast-forward" label="Received in advance" :value="Money::short($rows->sum('advance'))" hint2="Paid before its day" />
    <x-stat-card icon="ph-book-open" label="Income counts interest" :value="$on ? 'When earned' : 'When paid'" hint2="How the books count it" />
</div>

<section class="card p-5 mb-4">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="max-w-2xl"><h2 class="font-semibold">{{ $on ? 'The books count interest as it is earned' : 'The books count interest when it is paid' }}</h2>
            <p class="text-sm text-gray-600 mt-1">{{ $on ? 'Every night the day’s interest goes to income. A loan that is too late stops earning, and what was counted for it is taken back until it pays.' : 'You can count it day by day instead, as international accounting standards ask. The interest shown here goes to income today, and the rest follows every night.' }}</p></div>
        <form method="POST" action="{{ route('accounting.interest.save') }}" data-confirm="{{ $on ? 'Count interest only when it is paid? Interest not received yet leaves the income today.' : 'Count interest as it is earned? TZS '.number_format($rows->sum('due') - $rows->sum('advance')).' goes to income today.' }}">
            @csrf<input type="hidden" name="way" value="{{ $on ? 'paid' : 'earned' }}">
            <button type="submit" class="kade-btn {{ $on ? 'kade-btn-outline' : 'kade-btn-primary' }}">{{ $on ? 'Count it when paid' : 'Count it when earned' }}</button>
        </form>
    </div>
</section>

<x-statement title="Interest by loan" :period="'Up to '.today()->format('d F Y')">
    <x-slot:actions><a href="{{ route('accounting.interest', ['csv' => 1]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> Excel (CSV)</a></x-slot:actions>
    <table class="invoice-lines [&_td]:whitespace-nowrap">
        <thead><tr><th>Loan</th><th>Borrower</th><th class="num">Days late</th><th class="num">Earned, not received</th><th class="num">In suspense</th><th class="num">In advance</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr><td><a href="{{ route('loans.show', $row['loan']) }}" class="font-medium text-[#4E5186] hover:underline">{{ $row['loan']->loan_no }}</a></td><td><x-person :of="$row['loan']->client" /></td><td class="num">{{ (int) $row['loan']->days_overdue }}</td>
                    @foreach(['due', 'suspended', 'advance'] as $part)<td class="num">{{ number_format($row[$part]) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="6"><x-empty icon="ph-percent" title="No interest is open" subtitle="Running loans have paid all they earned." /></td></tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())<tfoot><tr class="is-grand"><td colspan="3">Total</td>@foreach(['due', 'suspended', 'advance'] as $part)<td class="num">{{ number_format($rows->sum($part)) }}</td>@endforeach</tr></tfoot>@endif
    </table>
</x-statement>
@endsection
