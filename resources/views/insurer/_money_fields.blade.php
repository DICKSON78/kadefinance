{{-- Amount, day, method and reference of any payment. $id keeps the field ids apart; $date names the date field; $amount fills it in. --}}
@php $date ??= 'received_on'; $amount ??= null; @endphp
<div class="grid sm:grid-cols-2 gap-4">
    <div><label class="form-label" for="{{ $id }}_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="{{ $id }}_amount" name="amount" min="0.01" step="0.01" :value="$amount" required /></div>
    <div><label class="form-label" for="{{ $id }}_date">Date <span class="req">*</span></label><x-form.input type="date" id="{{ $id }}_date" name="{{ $date }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
    <div><label class="form-label" for="{{ $id }}_method">Method <span class="req">*</span></label><x-form.select id="{{ $id }}_method" name="method" required><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option></x-form.select></div>
    <div><label class="form-label" for="{{ $id }}_reference">Reference</label><x-form.input id="{{ $id }}_reference" name="reference" maxlength="120" placeholder="Bank slip or transaction number" /></div>
</div>
