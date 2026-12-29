@extends('layouts.app')

@section('title', ($journal->exists ? 'Edit' : 'New').' Journal Entry - FedhaDesk')

@section('content')
@php
    $back = $journal->exists ? route('accounting.journals.show', $journal) : route('accounting.journals');
    $blank = ['coa_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''];
    $lines = array_values(array_map(fn ($line) => array_merge($blank, array_map('strval', $line)), old('lines', $journal->exists ? $journal->lines->map(fn ($line) => ['coa_id' => $line->coa_id, 'debit' => $line->debit > 0 ? (float) $line->debit : '', 'credit' => $line->credit > 0 ? (float) $line->credit : '', 'memo' => $line->memo])->all() : [$blank, $blank])));
@endphp
<x-page-head title="{{ $journal->exists ? 'Edit '.$journal->journal_no : 'New journal entry' }}" subtitle="It is saved as a draft and counts once it is posted" back="1" backUrl="{{ $back }}" />

<form method="POST" action="{{ $journal->exists ? route('accounting.journals.update', $journal) : route('accounting.journals.store') }}" class="card"
      x-data="{
          lines: @js($lines),
          total(side) { return this.lines.reduce((sum, line) => sum + (parseFloat(line[side]) || 0), 0) },
          get gap() { return Math.round((this.total('debit') - this.total('credit')) * 100) / 100 },
          money(amount) { return amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
      }">
    @csrf
    @if($journal->exists) @method('PUT') @endif
    <div class="grid sm:grid-cols-[12rem_minmax(0,1fr)_14rem] gap-4 p-5">
        <div><label class="form-label" for="entry_date">Date <span class="req">*</span></label><x-form.input type="date" id="entry_date" name="entry_date" value="{{ old('entry_date', ($journal->entry_date ?? today())->toDateString()) }}" required /></div>
        <div><label class="form-label" for="description">What for <span class="req">*</span></label><x-form.input id="description" name="description" value="{{ old('description', $journal->description) }}" required placeholder="Office rent for December" /></div>
        <div><label class="form-label" for="branch_id">Branch</label><x-form.select id="branch_id" name="branch_id"><option value="">All together</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id', $journal->branch_id) == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></div>
    </div>
    <div class="overflow-x-auto border-t border-[#EDF0F9]">
        <table class="kade-table min-w-[46rem]">
            <thead><tr><th class="w-2/5">Account</th><th class="text-right w-36">Debit</th><th class="text-right w-36">Credit</th><th>Note</th><th></th></tr></thead>
            <tbody>
                <template x-for="(line, index) in lines" :key="index">
                    <tr>
                        <td><x-form.select ::name="`lines[${index}][coa_id]`" x-model="line.coa_id" required aria-label="Account">
                            <option value="">Choose an account</option>
                            @foreach($coas as $coa)<option value="{{ $coa->id }}">{{ $coa->code }} {{ $coa->name }}</option>@endforeach
                        </x-form.select></td>
                        <td><x-form.input type="number" step="0.01" min="0" class="text-right" ::name="`lines[${index}][debit]`" x-model="line.debit" ::disabled="line.credit > 0" aria-label="Debit" /></td>
                        <td><x-form.input type="number" step="0.01" min="0" class="text-right" ::name="`lines[${index}][credit]`" x-model="line.credit" ::disabled="line.debit > 0" aria-label="Credit" /></td>
                        <td><x-form.input ::name="`lines[${index}][memo]`" x-model="line.memo" aria-label="Note" /></td>
                        <td><button type="button" class="kade-icon-btn kade-icon-btn-red" @click="lines.splice(index, 1)" x-show="lines.length > 2" aria-label="Remove line"><i class="ph ph-trash"></i></button></td>
                    </tr>
                </template>
            </tbody>
            <tfoot><tr class="bg-[#EDF0F9] font-semibold text-sm">
                <td class="px-4 py-3"><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="lines.push({ coa_id: '', debit: '', credit: '', memo: '' })"><i class="ph ph-plus"></i> Add line</button></td>
                <td class="px-4 py-3 text-right tabular-nums" x-text="money(total('debit'))"></td>
                <td class="px-4 py-3 text-right tabular-nums" x-text="money(total('credit'))"></td>
                <td class="px-4 py-3" colspan="2"><span x-show="gap !== 0" class="text-red-700">Debit and credit differ by <span x-text="money(Math.abs(gap))"></span></span><span x-show="gap === 0 && total('debit') > 0" class="text-green-700">Balanced</span></td>
            </tr></tfoot>
        </table>
    </div>
    <div class="flex justify-end gap-3 p-5">
        <a href="{{ $back }}" class="kade-btn kade-btn-outline">Cancel</a>
        <button type="submit" class="kade-btn kade-btn-primary" :disabled="gap !== 0 || total('debit') === 0">Save draft</button>
    </div>
</form>
@endsection
