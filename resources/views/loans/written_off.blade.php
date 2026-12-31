@extends('layouts.app')

@section('title', 'Written-off loans - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $owed = $loans->sum('owed');
    $back = $loans->sum('recovered');
@endphp
<x-page-head title="Written-off loans" subtitle="The books took the loss, but the borrowers still owe the money" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-eraser" label="Written off" :value="number_format($loans->count())" :hint2="Money::short($owed).' owed then'" />
    <x-stat-card icon="ph-hand-deposit" label="Recovered" :value="Money::short($back)" :hint2="$owed > 0 ? round($back / $owed * 100, 1).'% of it' : 'Nothing written off'" />
    <x-stat-card icon="ph-calendar-check" label="Recovered this quarter" :value="Money::short($thisQuarter)" hint2="For the MSP2 return" />
    <x-stat-card icon="ph-scales" label="Still owed" :value="Money::short(max(0, $owed - $back))" hint2="After what came back" />
</div>

<x-statement title="Written-off loans" :period="'Up to '.today()->format('d F Y')">
    <x-slot:actions><a href="{{ route('loans.written_off', ['csv' => 1]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> Excel (CSV)</a></x-slot:actions>
    <table class="invoice-lines [&_td]:whitespace-nowrap">
        <thead><tr><th>Loan</th><th>Borrower</th><th>Written off</th><th>Officer</th><th class="num">Owed then</th><th class="num">Recovered</th><th class="num">Still owed</th></tr></thead>
        <tbody>
            @forelse($loans as $row)
                <tr><td><a href="{{ route('loans.show', $row['loan']) }}" class="font-medium text-[#4E5186] hover:underline">{{ $row['loan']->loan_no }}</a></td><td><x-person :of="$row['loan']->client" /></td><td>{{ $row['loan']->written_off_at?->format('d M Y') }}</td><td>{{ $row['loan']->loanOfficer?->name ?? '—' }}</td>
                    <td class="num">{{ number_format($row['owed']) }}</td><td class="num">{{ number_format($row['recovered']) }}</td><td class="num font-semibold">{{ number_format(max(0, $row['owed'] - $row['recovered'])) }}</td></tr>
            @empty
                <tr><td colspan="7"><x-empty icon="ph-eraser" title="No loan is written off" subtitle="When one is, money that still comes in is followed here." /></td></tr>
            @endforelse
        </tbody>
        @if($loans->isNotEmpty())<tfoot><tr class="is-grand"><td colspan="4">Total</td><td class="num">{{ number_format($owed) }}</td><td class="num">{{ number_format($back) }}</td><td class="num">{{ number_format(max(0, $owed - $back)) }}</td></tr></tfoot>@endif
    </table>
</x-statement>
@endsection
