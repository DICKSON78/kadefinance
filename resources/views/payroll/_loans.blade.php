<x-section icon="ph-graduation-cap" title="Loans taken from the salary" subtitle="HESLB, SACCOS, bank or another lender">
    <x-slot:actions>@can('payroll.manage')<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('addLoan')"><i class="ph ph-plus"></i> Add</button>@endcan</x-slot:actions>
    <div class="divide-y divide-gray-100">
        @forelse($loans as $loan)
            @php($left = $loan->balance())
            <div class="flex items-center justify-between gap-3 py-3 text-sm">
                <div class="min-w-0"><p class="font-medium">{{ $loan->lender }} <span class="font-normal text-gray-600">{{ $loan->reference_no }}</span></p>
                    <p class="text-gray-600">{{ $loan->percent_of_basic !== null ? $loan->percent_of_basic.'% of basic salary' : 'TZS '.number_format($loan->monthly_amount) }} a month{{ $left === null ? '' : ', TZS '.number_format($left).' left' }}</p></div>
                <span class="flex items-center gap-1.5 shrink-0"><span class="badge {{ $left === 0.0 ? 'badge-green' : ($loan->status === 'Active' ? 'badge-blue' : 'badge-gray') }}">{{ $left === 0.0 ? 'Paid off' : ($loan->status === 'Active' ? 'Running' : 'Stopped') }}</span><x-record-actions kind="staff-loan" :record="$loan" /></span>
            </div>
        @empty
            <p class="text-sm text-gray-600 py-1">None.</p>
        @endforelse
    </div>
</x-section>
@can('payroll.manage')
<x-modal id="addLoan" size="lg" icon="ph-graduation-cap" title="Loan taken from the salary">
    <form method="POST" action="{{ route('payroll.loans.store', $employee) }}" class="space-y-4" x-data="{ how: 'percent' }">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Lender" name="lender" required><x-form.input id="lender" name="lender" list="lenders" value="{{ old('lender', 'HESLB') }}" required /><datalist id="lenders"><option value="HESLB"></option><option value="SACCOS"></option></datalist></x-field>
            <x-field label="Reference number" name="reference_no"><x-form.input id="reference_no" name="reference_no" value="{{ old('reference_no') }}" /></x-field>
            <x-field label="Take each month" name="how"><x-form.select id="how" x-model="how"><option value="percent">A share of basic salary</option><option value="fixed">A fixed amount</option></x-form.select></x-field>
            <div x-show="how === 'percent'"><x-field label="Percent" name="percent_of_basic" required hint="HESLB asks for 15%"><x-form.input type="number" step="0.01" min="0.1" max="100" id="percent_of_basic" name="percent_of_basic" value="{{ old('percent_of_basic', \App\Models\StaffLoan::HESLB_PERCENT) }}" ::disabled="how !== 'percent'" /></x-field></div>
            <div x-show="how === 'fixed'" x-cloak><x-field label="Amount (TZS)" name="monthly_amount" required><x-form.input type="number" step="0.01" min="1" id="monthly_amount" name="monthly_amount" value="{{ old('monthly_amount') }}" ::disabled="how !== 'fixed'" /></x-field></div>
            <x-field label="Owed now (TZS)" name="opening_balance" hint="Deductions stop when it is paid"><x-form.input type="number" step="0.01" min="0" id="opening_balance" name="opening_balance" value="{{ old('opening_balance') }}" /></x-field>
            <x-field label="First salary" name="first_month" required><x-form.input type="month" id="first_month" name="first_month" value="{{ old('first_month', today()->format('Y-m')) }}" required /></x-field>
        </div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addLoan')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Add</button></div>
    </form>
</x-modal>
@endcan
