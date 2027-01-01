@extends('layouts.app')

@section('title', $journal->journal_no.' - FedhaDesk')

@section('content')
@php
    $badges = ['Draft' => 'amber', 'Posted' => 'green', 'Voided' => 'red'];
    $automatic = in_array($journal->reference_type, \App\Services\JournalPoster::AUTOMATIC_TYPES, true);
@endphp
<x-page-head title="{{ $journal->journal_no }}" subtitle="Journal entry" back="1" backUrl="{{ route('accounting.journals') }}">
    <x-slot:actions>
        @if($journal->reference_type === null && $journal->status !== 'Voided')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('repeatJournal')"><i class="ph ph-repeat"></i> Repeat</button>@endif
        @if($journal->status === 'Draft')
            @if($journal->reference_type === null)<a href="{{ route('accounting.journals.edit', $journal) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>@endif
            <x-record-actions kind="journal" :record="$journal" labels />
            <form method="POST" action="{{ route('accounting.journals.post', $journal) }}">
                @csrf
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Post to the books</button>
            </form>
        @elseif($journal->status === 'Posted' && ! $automatic)
            <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('voidJournal')"><i class="ph ph-prohibit"></i> Void</button>
        @endif
    </x-slot:actions>
</x-page-head>

<x-statement title="Journal Entry" :period="$journal->journal_no">
    <div class="grid sm:grid-cols-2 gap-6 px-5 sm:px-7 pb-6">
        <div class="text-sm"><p class="text-gray-500 mb-1">What for</p><p class="text-base font-medium">{{ $journal->description }}</p></div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 sm:justify-self-end">
            <dt>Date</dt><dd>{{ $journal->entry_date->format('d M Y') }}</dd>
            <dt>Written by</dt><dd>{{ $journal->createdBy?->name ?? 'The system' }}</dd>
            @if($journal->approvedBy)<dt>Posted by</dt><dd>{{ $journal->approvedBy->name }}</dd>@endif
            @if($journal->voided_at)<dt>Voided by</dt><dd>{{ $journal->voidedBy?->name ?? 'Somebody who left' }}, {{ $journal->voided_at->format('d M Y H:i') }}</dd><dt>Reason</dt><dd>{{ $journal->void_reason }}</dd>@endif
            <dt>Status</dt><dd><span class="badge badge-{{ $badges[$journal->status] ?? 'gray' }}">{{ $journal->status }}</span></dd>
        </dl>
    </div>
    <table data-plain class="invoice-lines">
        <thead><tr><th>Code</th><th>Account</th><th>Note</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
        <tbody>
            @foreach($journal->lines as $line)
                <tr>
                    <td>{{ $line->coa?->code }}</td>
                    <td><a href="{{ route('accounting.ledger', ['coa_id' => $line->coa_id]) }}">{{ $line->coa?->name }}</a></td>
                    <td class="wrap text-gray-600">{{ $line->memo }}</td>
                    <td class="num">{{ $line->debit > 0 ? number_format($line->debit, 2) : '' }}</td>
                    <td class="num">{{ $line->credit > 0 ? number_format($line->credit, 2) : '' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td></td><td>Total</td><td></td><td class="num">{{ number_format($journal->lines->sum('debit'), 2) }}</td><td class="num">{{ number_format($journal->lines->sum('credit'), 2) }}</td></tr></tfoot>
    </table>
    @if($automatic)
        <x-slot:footer>This entry was posted by the system. To correct it, reverse the payment or record it came from.</x-slot:footer>
    @endif
</x-statement>

<x-modal id="repeatJournal" icon="ph-repeat" title="Repeat this journal" subtitle="Each time it is saved as a draft, for somebody to look at and post">
    <form method="POST" action="{{ route('accounting.journals.repeat', $journal) }}" class="space-y-4">
        @csrf
        <x-field label="Name" name="name" required><x-form.input id="name" name="name" maxlength="120" value="{{ old('name', Str::limit($journal->description, 110, '')) }}" required /></x-field>
        <div class="grid sm:grid-cols-2 gap-4">@include('accounting._repeat_times', ['first' => $journal->entry_date->addMonthNoOverflow()->toDateString()])</div>
        @include('insurer._buttons', ['modal' => 'repeatJournal', 'label' => 'Save'])
    </form>
</x-modal>
<x-modal id="voidJournal" icon="ph-prohibit" title="Void this entry" subtitle="It stays on record but no longer counts in the books">
    <form method="POST" action="{{ route('accounting.journals.void', $journal) }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="reason">Reason <span class="req">*</span></label><x-form.textarea id="reason" name="reason" rows="2" required></x-form.textarea></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('voidJournal')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Void entry</button></div>
    </form>
</x-modal>
@endsection
