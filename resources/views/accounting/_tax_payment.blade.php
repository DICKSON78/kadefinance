<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Paid from" name="payment_method" required><x-form.select id="{{ $id }}_method" name="payment_method"><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option></x-form.select></x-field>
    <x-field label="Paid on" name="paid_on" required><x-form.input type="date" id="{{ $id }}_on" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
</div>
<x-field label="Reference" name="reference" hint="The control number"><x-form.input id="{{ $id }}_reference" name="reference" maxlength="100" /></x-field>
