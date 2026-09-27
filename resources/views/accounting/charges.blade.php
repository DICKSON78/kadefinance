@extends('layouts.app')

@section('title', 'Charges & Fees - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-receipt" title="Charges & Fees" subtitle="Loan and savings charges configuration">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openAddModal()">
            <i class="fas fa-plus"></i>
            <span>Add Charge</span>
        </button>
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-receipt" tone="brand" label="Total Charges" value="{{ number_format($stats['total']) }}" />
    <x-stat-card icon="fa-check-circle" tone="green" label="Active" value="{{ number_format($stats['active']) }}" />
    <x-stat-card icon="fa-hand-holding-usd" tone="gold" label="Loan Charges" value="{{ number_format($stats['loan']) }}" />
    <x-stat-card icon="fa-exclamation-triangle" tone="red" label="Penalties" value="{{ number_format($stats['penalties']) }}" />
</div>

<!-- Charges table -->
<x-data-card title="Charges & Fees" :count="$charges->count()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>Code</th>
                <th>Name</th>
                <th>Type</th>
                <th class="text-right">Amount / %</th>
                <th>Collection</th>
                <th>Module</th>
                <th>Product</th>
                <th>Penalty</th>
                <th>Status</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($charges as $c)
            <tr>
                <td class="font-semibold" style="color:#800020;">{{ $c->code }}</td>
                <td>{{ $c->name }}</td>
                <td>{{ $c->charge_type === 'flat' ? 'Flat' : 'Percentage' }}</td>
                <td class="text-right tabular-nums">
                    @if($c->charge_type === 'flat')
                        TZS {{ number_format($c->amount) }}
                    @else
                        {{ number_format($c->percentage, 2) }}%
                    @endif
                </td>
                <td>{{ ucfirst(str_replace('_', ' ', $c->collection_type)) }}</td>
                <td>{{ ucfirst($c->module) }}</td>
                <td>{{ $products->firstWhere('id', $c->product_id)?->name ?? 'All' }}</td>
                <td>
                    @if($c->is_penalty)
                        <span class="badge badge-red">Penalty</span>
                    @else
                        <span class="text-gray-400">—</span>
                    @endif
                </td>
                <td>
                    <span class="badge badge-{{ $c->is_active ? 'green' : 'gray' }}">{{ $c->is_active ? 'Active' : 'Inactive' }}</span>
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <button onclick="editCharge({{ $c->id }})" class="kade-icon-btn kade-icon-btn-brand" title="Edit">
                            <i class="fas fa-pen"></i>
                        </button>
                        <form method="POST" action="{{ route('accounting.charges.toggle', $c) }}">
                            @csrf
                            <button type="submit" class="kade-icon-btn {{ $c->is_active ? 'kade-icon-btn-green' : 'kade-icon-btn-gray' }}" title="Toggle status">
                                <i class="fas fa-toggle-{{ $c->is_active ? 'on' : 'off' }}"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10">
                    <x-empty icon="fa-receipt" title="No charges defined" subtitle='Click "Add Charge" to create one.' />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-data-card>

<!-- Add/Edit Charge Modal -->
<div id="chargeModal" class="modal-overlay hidden" role="dialog" aria-modal="true">
    <div class="modal-content modal-content-xl">
        <div class="modal-content-header">
            <div class="flex items-center gap-3 min-w-0">
                <div class="section-icon"><i class="fas fa-receipt"></i></div>
                <div class="min-w-0">
                    <h3 class="truncate" id="modalTitle">Add Charge</h3>
                    <p class="truncate">Configure a charge or fee rule</p>
                </div>
            </div>
            <button type="button" class="modal-close" onclick="closeModal()" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
        <form method="POST" action="{{ route('accounting.charges.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="id" id="chargeId">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="form-label">Charge Name <span class="req">*</span></label>
                <x-form.input type="text" name="name" id="c_name" required />
            </div>
            <div>
                <label class="form-label">Charge Code <span class="req">*</span></label>
                <x-form.input type="text" name="code" id="c_code" required />
            </div>
            <div>
                <label class="form-label">Charge Type</label>
                <x-form.select name="charge_type" id="c_charge_type" onchange="toggleChargeType()">
                    <option value="flat">Flat Amount</option>
                    <option value="percentage">Percentage</option>
                </x-form.select>
            </div>
            <div id="flat_amount_group">
                <label class="form-label">Amount (TZS)</label>
                <x-form.input type="number" step="0.01" name="amount" id="c_amount" value="0" />
            </div>
            <div id="percentage_group" class="hidden">
                <label class="form-label">Percentage (%)</label>
                <x-form.input type="number" step="0.0001" name="percentage" id="c_percentage" value="0" />
            </div>
            <div>
                <label class="form-label">Collection Type</label>
                <x-form.select name="collection_type" id="c_collection_type">
                    <option value="disbursement">At Disbursement</option>
                    <option value="weekly">Weekly</option>
                    <option value="monthly">Monthly</option>
                    <option value="quarterly">Quarterly</option>
                    <option value="annually">Annually</option>
                    <option value="due_date">At Due Date</option>
                    <option value="overdue">On Overdue</option>
                    <option value="closure">At Closure</option>
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Payment Mode</label>
                <x-form.select name="payment_mode" id="c_payment_mode">
                    <option value="deduct_from_loan">Deduct from Loan</option>
                    <option value="paid_separately">Paid Separately</option>
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Module</label>
                <x-form.select name="module" id="c_module">
                    <option value="loan">Loan</option>
                    <option value="savings">Savings</option>
                    <option value="both">Both</option>
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Product (optional)</label>
                <x-form.select name="product_id" id="c_product_id">
                    <option value="">-- All Products --</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Income Account</label>
                <x-form.select name="income_account_id" id="c_income_account_id">
                    <option value="">-- Select --</option>
                    @foreach($coaAccounts as $a)
                        <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Receivable Account</label>
                <x-form.select name="receivable_account_id" id="c_receivable_account_id">
                    <option value="">-- Select --</option>
                    @foreach($coaAccounts as $a)
                        <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Penalty?</label>
                <x-form.select name="is_penalty" id="c_is_penalty">
                    <option value="0">No</option>
                    <option value="1">Yes</option>
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Active?</label>
                <x-form.select name="is_active" id="c_is_active">
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </x-form.select>
            </div>
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.textarea name="description" id="c_description" rows="2"></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
            <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal()">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-save"></i> Save Charge</button>
        </div>
        </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function toggleChargeType() {
    var val = document.getElementById('c_charge_type').value;
    document.getElementById('flat_amount_group').classList.toggle('hidden', val !== 'flat');
    document.getElementById('percentage_group').classList.toggle('hidden', val !== 'percentage');
}

function closeModal() {
    document.getElementById('chargeModal').classList.add('hidden');
    document.getElementById('chargeModal').classList.remove('flex');
}

function openAddModal() {
    document.getElementById('chargeId').value = '';
    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-receipt mr-2" style="color:#800020;"></i>Add Charge';
    ['c_name','c_code','c_amount','c_percentage','c_description'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('c_charge_type').value = 'flat';
    document.getElementById('c_collection_type').value = 'disbursement';
    document.getElementById('c_payment_mode').value = 'deduct_from_loan';
    document.getElementById('c_module').value = 'loan';
    ['c_product_id','c_income_account_id','c_receivable_account_id'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('c_is_penalty').value = '0';
    document.getElementById('c_is_active').value = '1';
    toggleChargeType();
    document.getElementById('chargeModal').classList.remove('hidden');
    document.getElementById('chargeModal').classList.add('flex');
}

function editCharge(id) {
    fetch('{{ route("accounting.charges") }}/' + id)
        .then(r => r.json())
        .then(data => {
            document.getElementById('chargeId').value = data.id;
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit mr-2" style="color:#800020;"></i>Edit Charge';
            document.getElementById('c_name').value = data.name;
            document.getElementById('c_code').value = data.code;
            document.getElementById('c_charge_type').value = data.charge_type;
            document.getElementById('c_amount').value = data.amount;
            document.getElementById('c_percentage').value = data.percentage;
            document.getElementById('c_collection_type').value = data.collection_type;
            document.getElementById('c_payment_mode').value = data.payment_mode;
            document.getElementById('c_module').value = data.module;
            document.getElementById('c_product_id').value = data.product_id || '';
            document.getElementById('c_income_account_id').value = data.income_account_id || '';
            document.getElementById('c_receivable_account_id').value = data.receivable_account_id || '';
            document.getElementById('c_is_penalty').value = data.is_penalty ? '1' : '0';
            document.getElementById('c_is_active').value = data.is_active ? '1' : '0';
            document.getElementById('c_description').value = data.description;
            toggleChargeType();
            document.getElementById('chargeModal').classList.remove('hidden');
            document.getElementById('chargeModal').classList.add('flex');
        })
        .catch(() => kfAlert('Failed to load charge details.'));
}
</script>
@endpush