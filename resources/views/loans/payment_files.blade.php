@extends('layouts.app')
@section('title', 'Payments from a file - FedhaDesk')
@section('content')
@php $problems = session('problems', []); @endphp
<x-page-head title="Payments from a file" subtitle="One file for the payments of many loans, such as a bank or salary deduction list" back="Repayments" :backUrl="route('loans.repayments')"><x-slot:actions><a href="{{ route('loans.payment_files.template') }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> Template</a></x-slot:actions></x-page-head>
@if($problems)<section class="card mb-4"><div class="card-header"><h2 class="font-semibold text-red-700">{{ count($problems) }} {{ Str::plural('line', count($problems)) }} to correct</h2></div><div class="max-h-96 overflow-auto"><table class="kade-table"><thead><tr><th class="w-24">Line</th><th>What is wrong</th></tr></thead><tbody>@foreach(array_slice($problems, 0, 100, true) as $line => $texts)<tr><td class="tabular-nums font-medium">{{ $line }}</td><td>{{ implode(' ', $texts) }}</td></tr>@endforeach</tbody></table></div>@if(count($problems) > 100)<p class="px-5 py-3 text-sm text-gray-600">The first 100 are shown.</p>@endif</section>@endif
<div class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">
    <section class="card lg:col-span-2"><x-list-tools :rows="$files" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>File</th><th>Recorded</th><th>By</th><th class="text-right">Payments</th><th class="text-right">Total (TZS)</th></tr></thead><tbody>
        @forelse($files as $file)<tr><td><a class="font-medium hover:underline" href="{{ route('loans.payment_files.show', $file) }}">{{ $file->name }}</a></td><td>{{ $file->created_at->format('d M Y H:i') }}</td><td>{{ $file->author?->name }}</td><td class="text-right tabular-nums">{{ number_format($file->payments) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($file->total) }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-file-csv" title="No files yet" /></td></tr>@endforelse</tbody></table></div><div class="px-4 py-2">{{ $files->links() }}</div></section>
    <x-section icon="ph-upload-simple" title="Send a file"><form method="POST" action="{{ route('loans.payment_files.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf
        <x-field label="CSV file" name="file" required hint="At most {{ number_format(\App\Services\PaymentFiles::MAX_ROWS) }} lines. It is saved only when every line is right."><input type="file" id="file" name="file" accept=".csv,.txt" class="kade-input" required></x-field>
        <p class="text-sm text-gray-600">Columns: {{ implode(', ', array_keys(\App\Services\PaymentFiles::COLUMNS)) }}. A reference is never taken twice, so the same file cannot count two times when it has them.</p>
        <button type="submit" class="kade-btn kade-btn-primary w-full justify-center">Check and record</button></form></x-section>
</div>
@endsection
