@php $loan = $claim->loan; $n = fn ($amount): string => 'TZS '.number_format((float) $amount, 2); $given = $claim->documents->pluck('type')->unique(); @endphp
<x-pdf.page title="Insurance claim" :number="$claim->claim_no" :institution="$institution" :meta="array_filter(['Policy' => $claim->insurer?->policy_no, 'Date' => ($claim->sent_on ?? now())->format('d M Y')])">
<div class="lb">To</div><div class="big">{{ $claim->insurer?->name }}</div>{{ $claim->insurer?->contact_person }}
<p class="txt" style="margin:4mm 0">We ask you to pay under the policy above for this borrower, whose loan carried your cover when it happened.</p>
<table class="itm"><tbody>@foreach(['Borrower' => $loan->client?->full_name, 'ID number' => $loan->client?->id_number, 'Loan' => $loan->loan_no.', '.$loan->product?->name, 'Amount of the loan' => $n($loan->disbursed_amount), 'Paid out on' => $loan->disbursement_date?->format('d M Y'), 'Premium' => $n($loan->insurance_premium), 'What happened' => $claim->event.', on '.$claim->event_date->format('d M Y'), 'Details' => $claim->details, 'Owed on the loan' => $n($claim->amount_claimed)] as $label => $text)@if(filled($text))<tr><th style="width:34%">{{ $label }}</th><td>{{ $text }}</td></tr>@endif @endforeach</tbody></table>
@if($given->isNotEmpty())<h3>Papers with this letter</h3><ul class="txt">@foreach($given as $type)<li>{{ $type }}</li>@endforeach</ul>@endif
<x-pdf.signs :people="[['Name and signature', 'For '.$institution->name, true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
