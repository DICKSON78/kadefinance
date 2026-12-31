@php
    $amount = (float) ($loan->disbursed_amount ?: ($loan->approved_amount ?? $loan->applied_amount));
    $given = $loan->disbursement_date;
@endphp
<x-pdf.page title="Guarantor statement" :number="$loan->loan_no" :institution="$institution" :lines="array_filter([$institution?->bot_license_no ? 'BOT Licence: '.$institution->bot_license_no : null])" :meta="['Borrower' => $loan->client?->full_name, 'Loan' => $loan->loan_no]">
<h3 style="margin-top:0">What you are asked to answer for</h3>
<table class="faced"><tr><td><table class="itm">
    <tr><th style="width:35%">Lender</th><td>{{ $institution?->name ?? '—' }}</td></tr>
    <tr><th>Address of the lender</th><td>{{ implode(', ', array_filter([$institution?->address, $institution?->phone, $institution?->email])) ?: '—' }}</td></tr>
    <tr><th>Loan number</th><td>{{ $loan->loan_no }}</td></tr>
    <tr><th>Name of the borrower</th><td>{{ $loan->client?->full_name }}</td></tr>
    <tr><th>Loan amount</th><td>TZS {{ number_format($amount, 2) }}</td></tr>
    <tr><th>Date the loan was granted</th><td>{{ $given?->format('d M Y') ?? ($loan->approval_date ? 'Approved on '.$loan->approval_date->format('d M Y').', not paid out yet' : 'Not granted yet') }}</td></tr>
    <tr><th>Interest</th><td>{{ $loan->rate_description }}</td></tr>
    <tr><th>Time to repay</th><td>{{ $loan->tenor }} {{ $loan->tenor_unit ?? 'months' }}</td></tr>
    <tr><th>Guarantor</th><td>{{ $guarantor->full_name }}</td></tr>
    <tr><th>ID and phone of the guarantor</th><td>{{ implode(', ', array_filter([trim($guarantor->id_type.' '.$guarantor->id_number), $guarantor->phone, $guarantor->address])) }}</td></tr>
</table></td><td class="f"><x-pdf.face :src="$face" /></td></tr></table>
<h3>Your liability</h3>
<ul class="txt">
    <li>If the borrower does not pay, the lender may ask you to pay what is owed on this loan: principal, interest, fees and late charges.</li>
    <li>Your liability ends when the loan is repaid in full.</li>
    <li>You may ask the lender at any time how much is still owed on the loan you guarantee.</li>
    <li>Do not sign if something here is not clear to you. You may ask for an explanation or advice first.</li>
</ul>
<h3>Declaration</h3>
<p class="txt">I, {{ $guarantor->full_name }}, have read this statement, or it was read to me in a language I understand. I agree to guarantee the loan described above, and I have received a copy of this statement.</p>
<x-pdf.signs :people="[['Guarantor signature and date', $guarantor->full_name], ['For the lender', 'Name, signature and date', true], ['Witness', 'Name, signature and date']]" :stamp="$stamp" />
<p class="quiet">Given under regulation 55 of the Microfinance (Non-Deposit Taking Microfinance Service Providers) Regulations, GN 679 of 2019.</p>
</x-pdf.page>
