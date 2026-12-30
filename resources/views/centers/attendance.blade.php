@extends('layouts.app')

@section('title', 'Collection sheet - '.$meeting->center->name.' - FedhaDesk')

@section('content')
@php
    $mayCollect = auth()->user()->can('loans.repay') && ! $meeting->meeting_date->isFuture() && $meeting->status !== 'Cancelled';
    $maySave = $mayCollect && auth()->user()->can('savings.transact');
    $mayMark = auth()->user()->can('clients.manage');
    $due = $sheet->sum(fn ($row) => $row['loans']->sum('due'));
@endphp

<x-page-head icon="ph-clipboard-text" title="Collection sheet" subtitle="{{ $meeting->center->name }}, {{ $meeting->meeting_date->format('l d M Y') }}">
    <x-slot:actions>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button>
        <a href="{{ route('centers.meetings', $meeting->center) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Meetings</a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Members" :value="number_format($sheet->count())" :hint2="$sheet->filter(fn ($row) => $row['record']?->present)->count().' came'" />
    <x-stat-card icon="ph-calendar-check" label="Due by this meeting" value="TZS {{ number_format($due) }}" hint2="Still unpaid" />
    <x-stat-card icon="ph-warning" label="Of which late" value="TZS {{ number_format($sheet->sum(fn ($row) => $row['loans']->sum('late'))) }}" hint2="Not paid on their day" />
    <x-stat-card icon="ph-hand-coins" label="Collected here" value="TZS {{ number_format($collected) }}" hint2="At this meeting" />
</div>

@if($sheet->isEmpty())
    <div class="card"><x-empty icon="ph-users-three" title="This center has no members yet" subtitle="Add members before collecting." /></div>
@else
    {{-- Two forms share the table: attendance is kept by whoever manages clients, money by whoever receives it. --}}
    <form id="attendanceForm" method="POST" action="{{ route('centers.attendance.save', $meeting) }}">@csrf</form>
    <form id="collectForm" method="POST" action="{{ route('centers.collect', $meeting) }}">@csrf<input type="hidden" name="collected_before" value="{{ $collected }}"></form>

    <div class="card">
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Came</th><th>Member</th><th>Loan</th><th class="text-right">Due</th><th class="text-right">Paid here</th><th class="text-right no-print">Pays now</th><th class="text-right">Saves</th></tr></thead>
                <tbody>
                    @foreach($sheet as $row)
                        @foreach($row['loans']->isEmpty() ? [null] : $row['loans'] as $line)
                            <tr>
                                <td>@if($loop->first)
                                    <input form="attendanceForm" type="hidden" name="attendance[{{ $row['client']->id }}][present]" value="0">
                                    <input form="attendanceForm" type="checkbox" class="w-4 h-4" name="attendance[{{ $row['client']->id }}][present]" value="1" aria-label="{{ $row['client']->full_name }} came" @checked($row['record']?->present ?? true) @disabled(! $mayMark)>
                                @endif</td>
                                <td>@if($loop->first)<span class="font-semibold">{{ $row['client']->full_name }}</span><span class="block text-xs text-gray-500">{{ $row['client']->client_no }}</span>@endif</td>
                                @if($line)
                                    <td><a href="{{ route('loans.show', $line['loan']) }}" class="hover:underline">{{ $line['loan']->loan_no }}</a>@if($line['late'] > 0)<span class="block text-xs text-red-700">{{ number_format($line['late']) }} is late</span>@endif</td>
                                    <td class="text-right tabular-nums">{{ number_format($line['due']) }}</td>
                                    <td class="text-right tabular-nums">{{ $line['paid'] > 0 ? number_format($line['paid']) : '' }}</td>
                                    <td class="text-right no-print">@if($mayCollect && in_array($line['loan']->status, ['Disbursed', 'Active']))<x-form.input form="collectForm" type="number" name="loans[{{ $line['loan']->id }}]" value="{{ old('loans.'.$line['loan']->id) }}" data-due="{{ $line['due'] }}" min="0" step="1" class="w-32 ml-auto text-right js-amount" aria-label="Amount paid on {{ $line['loan']->loan_no }}" />@endif</td>
                                @else
                                    <td colspan="4" class="text-gray-500">No running loan</td>
                                @endif
                                <td class="text-right">@if($loop->first && $row['savings'])
                                    @if($row['saved'] > 0)<span class="block text-xs text-gray-600">{{ number_format($row['saved']) }} saved here</span>@endif
                                    @if($maySave)<x-form.input form="collectForm" type="number" name="savings[{{ $row['savings']->id }}]" value="{{ old('savings.'.$row['savings']->id) }}" min="0" step="1" class="w-28 ml-auto text-right js-amount no-print" aria-label="Savings of {{ $row['client']->full_name }}" />@endif
                                @endif</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-[#EDF0F9] flex flex-wrap items-end justify-between gap-3 no-print">
            <div>@if($mayMark)<button form="attendanceForm" type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-check"></i> Save attendance</button>@endif</div>
            @if($mayCollect)
                <div class="flex flex-wrap items-end gap-3">
                    <button type="button" class="kade-btn kade-btn-outline" onclick="fillDue()">Everyone pays what is due</button>
                    <div><label class="form-label" for="payment_method">Received in</label><x-form.select form="collectForm" id="payment_method" name="payment_method"><option value="Cash">Cash</option><option value="Mobile_Money">Mobile Money</option><option value="Bank">Bank</option></x-form.select></div>
                    <button form="collectForm" type="submit" class="kade-btn kade-btn-primary">Post TZS <span id="sheetTotal">0</span></button>
                </div>
            @else
                <p class="text-sm text-gray-600">{{ $meeting->meeting_date->isFuture() ? 'Money can be posted on the day of the meeting.' : 'A cashier or director posts the money.' }}</p>
            @endif
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
    const amounts = [...document.querySelectorAll('.js-amount')];
    const total = () => { const box = document.getElementById('sheetTotal'); if (box) box.textContent = amounts.reduce((sum, input) => sum + (Number(input.value) || 0), 0).toLocaleString('en-US'); };
    const fillDue = () => { amounts.forEach(input => { if (input.dataset.due !== undefined && Number(input.dataset.due) > 0) input.value = Math.ceil(input.dataset.due); }); total(); };
    amounts.forEach(input => input.addEventListener('input', total));
    total();
</script>
@endpush
