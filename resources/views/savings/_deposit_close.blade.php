{{-- Closing a deposit: what the client gets and how. $gets is before a penalty typed by hand. --}}
<x-modal id="closeDepositModal" icon="ph-x" title="Close the deposit">
    <form action="{{ $action }}" method="POST" class="space-y-4">@csrf
        <dl class="text-sm divide-y divide-[#EDF0F9] [&>div]:flex [&>div]:justify-between [&>div]:py-2 [&_dt]:text-gray-600 [&_dd]:font-medium [&_dd]:tabular-nums">
            @foreach($lines as $label => $amount)<div><dt>{{ $label }}</dt><dd>TZS {{ number_format($amount) }}</dd></div>@endforeach
        </dl>
        @isset($typed)<x-field label="Early closing penalty (TZS)" name="early_close_penalty" hint="Taken from the interest"><x-form.input type="number" id="early_close_penalty" name="early_close_penalty" min="0" max="{{ $typed }}" value="0" /></x-field>@endisset
        <x-field label="Paid out in" name="payment_method" required><x-form.select id="close_method" name="payment_method"><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option>@if($deposit->savingsAccount)<option value="Savings">To savings {{ $deposit->savingsAccount->account_no }}</option>@endif</x-form.select></x-field>
        <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('closeDepositModal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Close and pay out</button></div>
    </form>
</x-modal>
