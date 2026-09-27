@extends('layouts.app')

@section('title', 'New Journal Entry')

@section('content')
<x-page-head icon="fa-book-open" title="New Journal Entry" subtitle="Create a balanced debits and credits journal entry">
    <x-slot:actions>
        <a href="{{ route('accounting.journals') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i> Back to Journals
        </a>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    @if($errors->any())
        <div class="filter-bar" style="border-left: 4px solid #dc2626;">
            <div class="w-full">
                <h3 class="font-semibold text-red-600 mb-2">Please fix the following errors:</h3>
                <ul class="list-disc list-inside text-sm text-red-700 space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('accounting.journals.store') }}" id="journalForm">
        @csrf

        {{-- Header Info --}}
        <x-section icon="fa-file-lines" title="Entry Information" subtitle="Date and description of the journal entry">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="form-label">Entry Date <span class="req">*</span></label>
                    <x-form.input type="date" name="entry_date" value="{{ old('entry_date', now()->format('Y-m-d')) }}" required />
                </div>
                <div>
                    <label class="form-label">Description <span class="req">*</span></label>
                    <x-form.input type="text" name="description" value="{{ old('description') }}" required placeholder="e.g. Monthly rent payment" />
                </div>
            </div>
        </x-section>

        {{-- Line Items --}}
        <x-section icon="fa-table-list" title="Line Items" subtitle="Add at least one debit and one credit line">
            <x-slot:actions>
                <button type="button" id="addLineBtn" class="kade-btn kade-btn-primary kade-btn-sm">+ Add Line</button>
            </x-slot:actions>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 border-b">
                            <th class="py-2 pr-4">Account <span class="req">*</span></th>
                            <th class="py-2 pr-4 w-32">Debit</th>
                            <th class="py-2 pr-4 w-32">Credit</th>
                            <th class="py-2 pr-4">Memo</th>
                            <th class="py-2 w-10"></th>
                        </tr>
                    </thead>
                    <tbody id="linesBody">
                        <tr class="journal-line">
                            <td class="py-2 pr-4">
                                <x-form.select name="lines[0][coa_id]" class="coa-select" required>
                                    <option value="">Select Account</option>
                                    @foreach($coas as $coa)
                                        <option value="{{ $coa->id }}">{{ $coa->code }} — {{ $coa->name }}</option>
                                    @endforeach
                                </x-form.select>
                            </td>
                            <td class="py-2 pr-4">
                                <x-form.input type="number" step="0.01" min="0" name="lines[0][debit]" class="debit-input text-right" placeholder="0.00" />
                            </td>
                            <td class="py-2 pr-4">
                                <x-form.input type="number" step="0.01" min="0" name="lines[0][credit]" class="credit-input text-right" placeholder="0.00" />
                            </td>
                            <td class="py-2 pr-4">
                                <x-form.input type="text" name="lines[0][memo]" placeholder="Optional note" />
                            </td>
                            <td class="py-2 text-center">
                                <button type="button" class="remove-line text-red-500 hover:text-red-700" title="Remove line">
                                    <svg class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm4 0a1 1 0 012 0v6a1 1 0 11-2 0V8z" clip-rule="evenodd"/>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-gray-200 text-gray-700 font-semibold">
                            <td class="py-2 pr-4 text-right">Totals</td>
                            <td class="py-2 pr-4 text-right font-mono tabular-nums" id="totalDebit">0.00</td>
                            <td class="py-2 pr-4 text-right font-mono tabular-nums" id="totalCredit">0.00</td>
                            <td class="py-2"></td>
                            <td class="py-2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div id="balanceMessage" class="mt-4 hidden text-sm font-medium"></div>
        </x-section>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('accounting.journals') }}" class="kade-btn kade-btn-outline">Cancel</a>
            <button type="submit" class="kade-btn kade-btn-gold">Save Journal Entry</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    let lineIndex = {{ old('lines') ? count(old('lines')) : 1 }};

    function recalcTotals() {
        let totalDebit = 0;
        let totalCredit = 0;

        document.querySelectorAll('#linesBody .journal-line').forEach(row => {
            const debit = parseFloat(row.querySelector('.debit-input').value) || 0;
            const credit = parseFloat(row.querySelector('.credit-input').value) || 0;
            totalDebit += debit;
            totalCredit += credit;
        });

        document.getElementById('totalDebit').textContent = totalDebit.toFixed(2);
        document.getElementById('totalCredit').textContent = totalCredit.toFixed(2);

        const message = document.getElementById('balanceMessage');
        if (totalDebit !== totalCredit || (totalDebit === 0 && totalCredit === 0)) {
            message.classList.remove('hidden');
            message.classList.add('text-red-600');
            message.textContent = totalDebit === 0 && totalCredit === 0
                ? 'Enter at least one debit and one credit amount.'
                : 'Unbalanced entry: Total debit must equal total credit.';
        } else {
            message.classList.add('hidden');
            message.classList.remove('text-red-600');
        }
    }

    function addLine() {
        const tbody = document.getElementById('linesBody');
        const template = `
            <tr class="journal-line">
                <td class="py-2 pr-4">
                    <select name="lines[${lineIndex}][coa_id]" class="coa-select w-full appearance-none rounded-xl border border-gray-200 bg-white py-2 pr-10 pl-3 text-sm text-gray-900 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]" required>
                        <option value="">Select Account</option>
                        ${coaOptions}
                    </select>
                </td>
                <td class="py-2 pr-4">
                    <input type="number" step="0.01" min="0" name="lines[${lineIndex}][debit]" class="debit-input text-right w-full rounded-xl border border-gray-200 bg-white py-2 px-3 text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]" placeholder="0.00">
                </td>
                <td class="py-2 pr-4">
                    <input type="number" step="0.01" min="0" name="lines[${lineIndex}][credit]" class="credit-input text-right w-full rounded-xl border border-gray-200 bg-white py-2 px-3 text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]" placeholder="0.00">
                </td>
                <td class="py-2 pr-4">
                    <input type="text" name="lines[${lineIndex}][memo]" class="w-full rounded-xl border border-gray-200 bg-white py-2 px-3 text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020]" placeholder="Optional note">
                </td>
                <td class="py-2 text-center">
                    <button type="button" class="remove-line text-red-500 hover:text-red-700" title="Remove line">
                        <svg class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm4 0a1 1 0 012 0v6a1 1 0 11-2 0V8z" clip-rule="evenodd"/>
                        </svg>
                    </button>
                </td>
            </tr>`;
        tbody.insertAdjacentHTML('beforeend', template);
        lineIndex++;
        bindEvents();
        recalcTotals();
    }

    function removeLine(btn) {
        if (document.querySelectorAll('#linesBody .journal-line').length <= 1) {
            return;
        }
        btn.closest('tr').remove();
        recalcTotals();
    }

    function bindEvents() {
        document.querySelectorAll('.remove-line').forEach(btn => {
            btn.onclick = function(e) {
                e.preventDefault();
                removeLine(this);
            };
        });

        document.querySelectorAll('.debit-input, .credit-input').forEach(input => {
            input.oninput = recalcTotals;
        });
    }

    const coaOptions = `@foreach($coas as $coa)
        <option value="{{ $coa->id }}">{{ $coa->code }} — {{ $coa->name }}</option>
    @endforeach`;

    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('addLineBtn').addEventListener('click', addLine);
        bindEvents();
        recalcTotals();
    });
</script>
@endpush
@endsection