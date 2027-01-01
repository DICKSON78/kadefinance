<x-modal id="payBill" icon="ph-hand-coins" title="Pay bill">
    <form method="POST" action="" class="space-y-4">
        @csrf
        <p class="text-sm font-medium" data-name></p>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Amount (TZS)" name="pay_amount" required><x-form.input type="number" id="pay_amount" name="amount" min="1" step="0.01" oninput="showKept()" required /></x-field>
            <x-field label="Date" name="paid_on" required><x-form.input type="date" id="paid_on" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
            <x-field label="Paid from" name="pay_method" required><x-form.select id="pay_method" name="payment_method">@foreach(['Bank', 'Mobile_Money', 'Cash'] as $method)<option value="{{ $method }}">{{ str_replace('_', ' ', $method) }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Bank or phone reference" name="pay_reference"><x-form.input id="pay_reference" name="reference_no" maxlength="100" /></x-field>
        </div>
        <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="same_reference" value="1"> The same bank payment also covers another bill</label>
        <p class="notice notice-info !flex-nowrap hidden" data-kept><i class="ph ph-info"></i><span></span></p>
        @include('insurer._buttons', ['modal' => 'payBill', 'label' => 'Record payment'])
    </form>
</x-modal>
@push('scripts')
<script>
    let billTax = { rate: 0, vatRate: 0, vatShare: 0 };
    function payBillForm(url, name, left, rate, vatRate, vatShare) {
        const form = document.querySelector('#payBill form');
        form.action = url;
        form.querySelector('[data-name]').textContent = name;
        form.amount.value = left; form.amount.max = left;
        billTax = { rate, vatRate, vatShare };
        showKept();
        openModal('payBill');
    }
    // What is kept back for TRA, and what reaches the supplier.
    function showKept() {
        const amount = parseFloat(document.getElementById('pay_amount').value) || 0;
        const vat = amount * billTax.vatShare, base = amount - vat;
        const kept = Math.round(base * billTax.rate / 100) + Math.min(vat, Math.round(base * billTax.vatRate / 100));
        const note = document.querySelector('#payBill [data-kept]');
        note.classList.toggle('hidden', kept <= 0);
        note.querySelector('span').textContent = 'TZS ' + Math.round(amount - kept).toLocaleString() + ' goes to the supplier. TZS ' + Math.round(kept).toLocaleString() + ' is kept back and handed to TRA.';
    }
</script>
@endpush
