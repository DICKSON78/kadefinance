@extends('layouts.app')

@section('title', 'Payroll Payheads - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'payroll'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-coins"></i></div>
        <div>
            <h1>Payroll Payheads</h1>
            <p class="subtitle">Earning and deduction types used when processing payroll</p>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">All Payheads</h3>
        <button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="document.getElementById('payheadForm').classList.toggle('hidden')">
            <i class="ph ph-plus"></i> New Payhead
        </button>
    </div>

    <form method="POST" action="{{ route('payroll.payheads.store') }}" id="payheadForm" class="hidden border-b border-gray-200 p-5 grid grid-cols-1 md:grid-cols-4 gap-4" style="background:#faf7f5;">
        @csrf
        <input type="hidden" name="id" id="ph_id" value="">
        <div>
            <label class="form-label">Code *</label>
            <x-form.input type="text" name="code" id="ph_code" placeholder="BASIC, TAX, NHIF..." required/>
        </div>
        <div>
            <label class="form-label">Name *</label>
            <x-form.input type="text" name="name" id="ph_name" required/>
        </div>
        <div>
            <label class="form-label">Type *</label>
            <x-form.select name="type" id="ph_type" onchange="toggleType()">
                <option value="Earning">Earning</option>
                <option value="Deduction">Deduction</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Category</label>
            <x-form.input type="text" name="category" id="ph_category" placeholder="Basic, Allowance, Tax, ..."/>
        </div>
        <div>
            <label class="form-label">Default Amount (TZS)</label>
            <x-form.input type="number" step="0.01" min="0" name="default_amount" id="ph_amount"/>
        </div>
        <div class="flex flex-wrap items-end gap-x-4 gap-y-1">
            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" name="is_percentage" id="ph_pct" value="1" onchange="togglePct()"> Percentage
            </label>
            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" name="is_taxable" id="ph_taxable" value="1" checked> Taxable
            </label>
            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" name="is_pf_applicable" id="ph_pension" value="1" checked> Counts for NSSF
            </label>
        </div>
        <div id="pct_block" class="hidden">
            <label class="form-label">Percentage Value (%)</label>
            <x-form.input type="number" step="0.01" min="0" max="100" name="percentage_value" id="ph_pct_value"/>
        </div>
        <div id="pct_of_block" class="hidden">
            <label class="form-label">Percentage Of</label>
            <x-form.select name="percentage_of" id="ph_pct_of">
                <option value="">Basic Salary</option>
                @foreach(\App\Models\PayrollPayhead::where('type', 'Earning')->orderBy('name')->get() as $er)
                <option value="{{ $er->id }}">{{ $er->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">GL Account</label>
            <x-form.select name="coa_id" id="ph_coa">
                <option value="">— select —</option>
                @foreach($coas as $coa)
                <option value="{{ $coa->id }}">{{ $coa->code }} — {{ $coa->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div class="md:col-span-4 flex items-center justify-end gap-2">
            <span class="text-xs text-gray-400 mr-auto">Allowances are taxed unless the law leaves them out, for example money that only repays costs. Earnings post to 5100, deductions to the chosen account or 2300.</span>
            <button type="button" class="kade-btn kade-btn-outline" onclick="document.getElementById('payheadForm').classList.add('hidden')">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Payhead</button>
        </div>
    </form>

    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th data-mark="ph-list-checks">Name</th>
                    <th>Type</th>
                    <th>Category</th>
                    <th class="text-right">Default Amount</th>
                    <th class="text-right">%</th>
                    <th>GL Account</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payheads as $payhead)
                <tr>
                    <td class="font-mono text-xs">{{ $payhead->code }}</td>
                    <td class="font-semibold text-gray-900">{{ $payhead->name }}@if($payhead->type === 'Earning' && ! $payhead->is_taxable)<span class="block text-xs font-normal text-gray-600">Not taxed</span>@endif</td>
                    <td><span class="badge badge-{{ $payhead->type === 'Earning' ? 'green' : 'amber' }}">{{ $payhead->type }}</span></td>
                    <td class="text-gray-600 text-sm">{{ $payhead->category ?? '—' }}</td>
                    <td class="text-right">{{ $payhead->default_amount ? 'TZS ' . number_format($payhead->default_amount) : '—' }}</td>
                    <td class="text-right">{{ $payhead->is_percentage ? $payhead->percentage_value . '% ' . ($payhead->percentageOf?->name ?? 'of Basic') : '—' }}</td>
                    <td class="text-sm text-gray-600">{{ $payhead->coa ? $payhead->coa->code . ' ' . $payhead->coa->name : '—' }}</td>
                    <td><span class="badge badge-{{ $payhead->status === 'Active' ? 'green' : 'gray' }}">{{ $payhead->status }}</span></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="editPh(this)"
                                data-id="{{ $payhead->id }}" data-code="{{ $payhead->code }}" data-name="{{ $payhead->name }}"
                                data-type="{{ $payhead->type }}" data-category="{{ $payhead->category ?? '' }}"
                                data-amount="{{ $payhead->default_amount }}" data-pct="{{ $payhead->is_percentage ? 1 : 0 }}"
                                data-pctval="{{ $payhead->percentage_value }}" data-pctof="{{ $payhead->percentage_of ?? '' }}"
                                data-coa="{{ $payhead->coa_id ?? '' }}" data-taxable="{{ (int) $payhead->is_taxable }}" data-pension="{{ (int) $payhead->is_pf_applicable }}">
                                <i class="ph ph-pencil-simple-line"></i>
                            </button>
                            <form method="POST" action="{{ route('payroll.payheads.toggle', $payhead) }}" class="inline" data-confirm="Toggle status?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-{{ $payhead->status === 'Active' ? 'eye-slash' : 'eye' }}"></i></button>
                            </form>
                            <x-record-actions kind="payhead" :record="$payhead" />
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center py-12">
                        <i class="ph ph-coins text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No payheads yet. Create one above. A <strong>BASIC</strong> earning payhead is needed for salaries.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
function showForm() { document.getElementById('payheadForm').classList.remove('hidden'); window.scrollTo({top: 0, behavior: 'smooth'}); }
function toggleType() { document.getElementById('ph_coa').disabled = document.getElementById('ph_type').value !== 'Deduction'; }
function togglePct() {
    var p = document.getElementById('ph_pct').checked;
    document.getElementById('pct_block').classList.toggle('hidden', !p);
    document.getElementById('pct_of_block').classList.toggle('hidden', !p);
}
function editPh(btn) {
    var d = btn.dataset;
    document.getElementById('ph_id').value = d.id;
    document.getElementById('ph_code').value = d.code;
    document.getElementById('ph_name').value = d.name;
    document.getElementById('ph_type').value = d.type;
    document.getElementById('ph_category').value = d.category;
    document.getElementById('ph_amount').value = d.amount;
    document.getElementById('ph_pct').checked = d.pct == 1;
    document.getElementById('ph_pct_value').value = d.pctval;
    document.getElementById('ph_pct_of').value = d.pctof || '';
    document.getElementById('ph_coa').value = d.coa || '';
    document.getElementById('ph_taxable').checked = d.taxable == 1;
    document.getElementById('ph_pension').checked = d.pension == 1;
    togglePct();
    toggleType();
    showForm();
}
</script>
@endsection