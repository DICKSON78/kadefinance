@extends('layouts.app')
@section('title', 'Proof of records - FedhaDesk')
@section('content')
@php $kinds = $look['kinds'] ?? []; $records = array_sum(array_column($kinds, 'records')); @endphp
<x-page-head title="Proof of records" subtitle="Journals and the audit trail are sealed every hour, so a change made behind the system shows"><x-slot:actions><form method="POST" action="{{ route('audit.seals.look') }}" data-audit>@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-seal-check"></i> Seal and check now</button></form></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-seal-check', 'Records', $look ? ($look['whole'] ? 'Untouched' : 'Changed') : 'Not checked yet', $look ? 'Checked '.\Carbon\Carbon::parse($look['at'])->format('d M Y H:i') : 'Press the button above'],
    ['ph-stack', 'Sealed', number_format($records), 'Journals and actions'],
    ['ph-link', 'Seals', number_format(array_sum(array_column($kinds, 'seals'))), 'Each made from the one before it'],
    ['ph-hourglass-medium', 'Not sealed yet', number_format(array_sum(array_column($kinds, 'waiting'))), 'They are taken in the next hour'],
]" />
<div class="grid lg:grid-cols-2 gap-4 mb-4">
    @foreach($kinds as $row)
    <section class="card p-5"><div class="flex items-center justify-between gap-3"><h2 class="font-semibold">{{ $row['name'] }}</h2><span class="badge badge-{{ $row['whole'] ? 'green' : 'red' }}">{{ $row['whole'] ? 'As they were written' : 'Changed' }}</span></div>
        <p class="text-sm text-gray-600 mt-1">{{ number_format($row['records']) }} records in {{ number_format($row['seals']) }} {{ Str::plural('seal', $row['seals']) }}</p>
        @if($row['broken'])<p class="mt-3 text-red-700">{{ $row['broken'] }}. Compare these records with the backup of that day.</p>@endif
        @if($row['code'])<p class="form-label mt-4">Code of the last seal</p><p class="font-mono text-sm break-all rounded-xl bg-[#F4F6FB] p-3 select-all">{{ $row['code'] }}</p>@endif</section>
    @endforeach
</div>
<section class="card p-5"><h2 class="font-semibold">A code you kept</h2><p class="text-sm text-gray-600 mt-1 max-w-3xl">Write the last code in your own papers, or print the audit report. Next time, put it here: if it is still in the chain and the chain is whole, nothing before it was changed, not even by somebody who can reach the database.</p>
    <form method="GET" data-manual class="flex flex-col sm:flex-row gap-3 mt-4 max-w-3xl"><x-form.input name="code" value="{{ $code }}" maxlength="80" placeholder="At least the first 16 signs" aria-label="Code" class="flex-1" /><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-magnifying-glass"></i> Look it up</button></form>
    @if($code !== '')<p class="mt-4 font-medium {{ $found && ($look['whole'] ?? false) ? 'text-green-700' : 'text-red-700' }}">{{ match (true) { ! $found => 'This code is not in the chain. Either it was copied wrongly, or the records before it were replaced.', ! ($look['whole'] ?? false) => 'The code is in the chain, but the chain was not found whole. Check it again now.', default => 'It is the seal of '.$found->created_at->format('d M Y H:i').' ('.\App\Services\AuditSeals::KINDS[$found->kind].'). Nothing before it was changed.' } }}</p>@endif
</section>
@endsection
