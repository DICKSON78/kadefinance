<div x-data="{ through: 'Mobile_Money' }" class="space-y-4">
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Amount (TZS)" name="r_amount" required><x-form.input type="number" id="r_amount" name="amount" min="1" step="0.01" max="{{ $owed }}" value="{{ $owed }}" required /></x-field>
        <x-field label="Date" name="r_date" required><x-form.input type="date" id="r_date" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
        <x-field label="Through" name="r_method" required><x-form.select id="r_method" name="payment_method" x-model="through" required><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option><option value="Bank">Bank</option>@if($accounts->isNotEmpty())<option value="Savings">Into savings</option>@endif</x-form.select></x-field>
        <div x-show="through !== 'Savings'"><x-field label="Reference" name="r_ref"><x-form.input id="r_ref" name="reference" maxlength="100" /></x-field></div>
        @if($accounts->isNotEmpty())<div x-show="through === 'Savings'" x-cloak><x-field label="Savings account" name="r_savings"><x-form.select id="r_savings" name="savings_account_id">@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->account_no }}</option>@endforeach</x-form.select></x-field></div>@endif
    </div>
</div>
