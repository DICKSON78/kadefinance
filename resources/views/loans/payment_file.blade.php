@extends('layouts.app')
@section('title', $file->name.' - FedhaDesk')
@section('content')
<x-page-head :title="$file->name" :subtitle="number_format($file->payments).' payments, TZS '.number_format($file->total)" back="Payments from a file" :backUrl="route('loans.payment_files')" />
<section class="card"><x-list-tools :rows="$payments" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Receipt</th><th>Loan</th><th>Borrower</th><th>Paid on</th><th>Reference</th><th class="text-right">Amount</th><th></th></tr></thead><tbody>
    @foreach($payments as $row)<tr><td>{{ $row->payment_no }}</td><td><a class="font-medium hover:underline" href="{{ route('loans.show', $row->loan_id) }}#payments">{{ $row->loan?->loan_no }}</a></td><td><x-person :of="$row->loan?->client" /></td><td>{{ $row->payment_date->format('d M Y') }}</td><td>{{ $row->reference ?? '—' }}</td><td class="text-right tabular-nums">{{ number_format($row->amount) }}</td><td>@if($row->reversed_at)<span class="badge badge-red">Reversed</span>@endif</td></tr>@endforeach
</tbody></table></div></section><div class="mt-4">{{ $payments->links() }}</div>
@endsection
