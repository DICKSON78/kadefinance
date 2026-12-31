@php $n = fn ($amount) => number_format((float) $amount, 2); @endphp
<x-pdf.page title="Recurring deposit" :number="$deposit->deposit_no" :badge="$deposit->status" :institution="$deposit->institution" :stamp="\App\Services\Stamp::onPaper($deposit->institution)" :meta="['Begins' => $deposit->start_date->format('d M Y'), 'Ends' => $deposit->maturity_date?->format('d M Y')]">
<table class="two"><tr>
    <td><div class="lb">Deposit of</div><div class="big">{{ $deposit->client?->full_name }}</div>{{ $deposit->client?->client_no }}</td>
    <td><div class="lb">Product</div>{{ $deposit->product?->name }}<br>{{ (float) $deposit->interest_rate }}% a year, fixed to the end</td>
</tr></table>
<table class="kpi" style="margin:5mm 0"><tr>
    <td><span>Contribution</span><b>{{ $n($deposit->installment_amount) }}</b><p>{{ mb_strtolower(\App\Models\RecurringDeposit::EVERY[$deposit->installment_frequency] ?? $deposit->installment_frequency) }}</p></td>
    <td><span>Paid</span><b>{{ $deposit->paid_installments }} of {{ $deposit->total_installments }}</b></td><td><span>Held today</span><b>{{ $n($deposit->balance) }}</b></td>
    <td><span>Late contribution</span><b>{{ (float) $deposit->missed_fee > 0 ? $n($deposit->missed_fee) : 'No fee' }}</b>@if((float) $deposit->missed_fee > 0)<p>after {{ (int) $deposit->grace_days }} days</p>@endif</td>
</tr></table>
<table class="itm"><thead><tr><th>No.</th><th>Due</th><th class="r">Amount</th><th>Paid on</th><th>How</th><th class="r">Late fee</th><th>Status</th></tr></thead><tbody>
@foreach($deposit->installments as $one)<tr><td>{{ $one->installment_no }}</td><td>{{ $one->due_date?->format('d M Y') }}</td><td class="r">{{ $n($one->amount) }}</td><td>{{ $one->paid_date?->format('d M Y') }}</td><td>{{ trim(str_replace('_', ' ', (string) $one->payment_method).' '.$one->payer_reference) }}</td><td class="r">{{ (float) $one->late_fee > 0 ? $n($one->late_fee) : '' }}</td><td>{{ $one->status }}</td></tr>@endforeach
</tbody></table>
<x-pdf.signs :people="[['Owner of the deposit', $deposit->client?->full_name], ['For the institution', $deposit->institution?->name]]" />
</x-pdf.page>
