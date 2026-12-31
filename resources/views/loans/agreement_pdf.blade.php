@php
    $signers = [['Borrower signature and date', $loan->client?->full_name]];
    foreach ($loan->coBorrowers as $person) { $signers[] = ['Co-borrower signature and date', $person->full_name]; }
    foreach (array_filter([$loan->guarantor1, $loan->guarantor2]) as $person) { $signers[] = ['Guarantor signature and date', $person->full_name]; }
    if (! $signing) { $signers[] = ['For the lender', 'Name, signature and date', true]; }
@endphp
<x-pdf.page title="Loan agreement" :number="$loan->loan_no" :institution="$institution" :lines="array_filter([$institution?->bot_license_no ? 'BOT Licence: '.$institution->bot_license_no : null])" :badge="$loan->status === 'Pending' ? 'Draft' : null" :meta="['Product' => $loan->product?->name, 'Paid out' => $loan->disbursement_date?->format('d M Y'), 'Ends on' => $loan->maturity_date?->format('d M Y')]">
<h3 style="margin-top:0">1. Parties</h3>
    <table class="faced"><tr><td><table class="itm">
        <tr><th style="width:18%">Lender</th><td colspan="3">{{ $institution?->name ?? '—' }} (hereafter "the Lender")</td></tr>
        <tr>
            <th>Borrower</th>
            <td style="width:40%">{{ $loan->client?->full_name }} ({{ $loan->client?->gender }})</td>
            <th style="width:18%">ID</th>
            <td>{{ implode(': ', array_filter([$loan->client?->id_type, $loan->client?->id_number])) ?: '—' }}</td>
        </tr>
        <tr><th>Address</th><td>{{ $loan->client?->address ?? '—' }}</td><th>Phone</th><td>{{ $loan->client?->phone }}</td></tr>
        @if($loan->guarantor1)
        <tr><th>Guarantor 1</th><td>{{ $loan->guarantor1?->full_name }}</td><th>ID</th><td>{{ $loan->guarantor1?->id_number }}</td></tr>
        @endif
        @if($loan->guarantor2)
        <tr><th>Guarantor 2</th><td>{{ $loan->guarantor2?->full_name }}</td><th>ID</th><td>{{ $loan->guarantor2?->id_number }}</td></tr>
        @endif
    </table></td><td class="f"><x-pdf.face :src="$face" /></td></tr></table>

    <h3>2. Loan Terms (BOT Reg. 39 disclosure)</h3>
    <table class="itm">
        <tr><th style="width:35%">Loan Reference</th><td>{{ $loan->loan_no }}</td></tr>
        <tr><th>Loan Product</th><td>{{ $loan->product?->name }}</td></tr>
        <tr><th>Principal Amount (TZS)</th><td>{{ number_format($principal, 2) }}</td></tr>
        @if($loan->isForeign())<tr><th>Currency of the Loan</th><td><b>{{ $loan->say($principal, $loan->rateAtPayout()) }}</b>. The borrower owes this loan, its interest and its charges in {{ $loan->currency }}. The principal and fees are at 1 {{ $loan->currency }} = TZS {{ number_format($loan->rateAtPayout(), 2) }} and the installments at {{ number_format((float) $loan->fx_rate, 2) }}; what is unpaid follows the exchange rate of the day it is paid.</td></tr>@endif
        <tr><th>Interest Rate</th><td>{{ $loan->rate_description }}</td></tr>
        <tr><th>Interest Rate per Year (nominal)</th><td>{{ number_format($nominalRate, 2) }}%</td></tr>
        @if($effectiveRate !== null)
        <tr><th>Effective Annual Rate (fees included)</th><td>{{ number_format($effectiveRate, 2) }}%</td></tr>
        @endif
        <tr><th>Late Payment Penalty</th><td>{{ $loan->penalty_description }}</td></tr>
        <tr><th>Tenor</th><td>{{ $loan->tenor }} {{ $loan->tenor_unit ?? 'month(s)' }}</td></tr>
        <tr><th>Disbursement Date</th><td>{{ $loan->disbursement_date?->format('d M Y') ?? 'Not paid out yet. The dates below are as if it were paid out on '.today()->format('d M Y') }}</td></tr>
        <tr><th>Maturity Date</th><td>{{ ($loan->maturity_date ?? $loan->schedules->last()?->due_date)?->format('d M Y') ?? '—' }}</td></tr>
        <tr><th>Processing Fee</th><td>TZS {{ number_format((float) $loan->processing_fee, 2) }}</td></tr>
        <tr><th>Insurance Fee</th><td>TZS {{ number_format((float) $loan->insurance_fee, 2) }}</td></tr>
        @foreach($loan->charges->whereIn('charge.collection_type', [\App\Models\Charge::AT_PAYOUT]) as $charge)
        <tr><th>{{ $charge->charge?->name }}</th><td>TZS {{ number_format((float) $charge->amount, 2) }}</td></tr>
        @endforeach
        <tr><th>Total Interest</th><td>TZS {{ number_format($loan->schedules->sum('interest'), 2) }}</td></tr>
        <tr><th>Total Repayable (TZS)</th><td>{{ number_format($loan->disbursement_date ? $loan->totalDue : $loan->schedules->sum('total'), 2) }}</td></tr>
        @if($loan->givesGoods())
        <tr><th>Goods on This Loan</th><td>@foreach($loan->goods as $good){{ $good->quantity }} x {{ $good->description }}{{ $good->serial_no ? ' ('.$good->serial_no.')' : '' }}, TZS {{ number_format($good->total(), 2) }}<br>@endforeach Bought from {{ $loan->vendor?->name }}. The Lender pays the seller TZS {{ number_format($principal - $loan->deductions(), 2) }}, and the Borrower pays the rest. The loan does not reach the Borrower as money.</td></tr>
        @endif
        <tr><th>Collateral</th><td>
            @forelse($loan->collaterals->where('status', 'Active') as $collateral)
                {{ $collateral->type?->name }}: {{ $collateral->description }} (TZS {{ number_format($collateral->value) }})@if(! $loop->last)<br>@endif
            @empty
                None
            @endforelse
        </td></tr>
        @if($loan->coBorrowers->isNotEmpty())<tr><th>Borrowing Together</th><td>{{ $loan->coBorrowers->pluck('full_name')->implode(', ') }}. Each of them owes the whole loan.</td></tr>@endif
        <tr><th>Costs of Recovering the Loan</th><td>{{ $limits['recovery_costs'] }}</td></tr>
        <tr><th>Purpose of Loan</th><td>{{ $loan->purpose ?? '—' }}</td></tr>
    </table>

    <h3 style="page-break-after:avoid">3. Repayment Schedule</h3>
    <table class="itm">
        <thead><tr><th style="width:6%">#</th><th>Due Date</th><th class="r">Principal</th><th class="r">Interest</th><th class="r">Fees</th><th class="r">Total</th><th class="r">Left after it</th></tr></thead><tbody>
        @foreach($loan->schedules as $s)
            <tr>
                <td>{{ $s->installment_no }}</td>
                <td style="white-space:nowrap">{{ $s->due_date?->format('d M Y') }}</td>
                <td class="r">{{ number_format($s->principal, 2) }}</td>
                <td class="r">{{ number_format($s->interest, 2) }}</td>
                <td class="r">{{ number_format($s->fees, 2) }}</td>
                <td class="r">{{ number_format($s->total, 2) }}</td>
                <td class="r">{{ number_format($loan->schedules->where('installment_no', '>', $s->installment_no)->sum('total'), 2) }}</td>
            </tr>
        @endforeach
        <tr class="sub">
            <td colspan="2">TOTAL</td>
            <td class="r">{{ number_format($loan->schedules->sum('principal'), 2) }}</td>
            <td class="r">{{ number_format($loan->schedules->sum('interest'), 2) }}</td>
            <td class="r">{{ number_format($loan->schedules->sum('fees'), 2) }}</td>
            <td class="r">{{ number_format($loan->schedules->sum('total'), 2) }}</td>
            <td></td>
        </tr>
    </tbody></table>

    <div class="note">The Borrower acknowledges they have received a copy of this agreement and the repayment schedule.</div>

    <h3>4. Borrower Rights and Protections</h3>
    <ul class="txt">
        <li>The Borrower has the right to a written copy of this agreement and repayment schedule (BOT Reg. 39).</li>
        <li>All fees, charges and the interest method were disclosed before disbursement; no other charge shall be imposed unless agreed in writing.</li>
        <li>The Borrower may repay the loan early in full or in part; the Lender shall not impose a penalty for prepayment. If the loan is repaid in full early, no interest is charged for the remaining period (Reg. 42).</li>
        <li>Each payment settles interest due first, then fees and penalties, then principal (Reg. 42).</li>
        <li>Any complaint may be lodged with the Lender's client-complaints process, and unresolved complaints may be escalated to the Bank of Tanzania.</li>
        <li>The Lender shall not require or seize the Borrower's identification document, passbook or similar items as collateral.</li>
        <li>This loan is non-deposit-secured unless expressly agreed otherwise.</li>
    </ul>

    @if($loan->collaterals->where('status', 'Active')->isNotEmpty())
    <h3>Notice of Security Interest</h3>
    <p class="txt">The items under Collateral in Section 2 secure this loan until it is repaid in full. While it runs, the Borrower may not
        sell them, give them away or pledge them to somebody else without written consent of the Lender. If the loan is not paid, the Lender may sell them
        after a written demand: <strong>{{ $limits['notice_days'] }} days</strong> after it, or <strong>sixty days</strong> for mortgaged property. An independent registered valuer
        values them first, and what remains after the loan and the costs belongs to the Borrower (Reg. 41).</p>
    @endif

    <h3>5. Default and Consequences</h3>
    <p class="txt">
        If any installment is unpaid by its due date, penalties accrue per the product terms (Section 2). A loan
        past due by <strong>90 days or more</strong> is classified <strong>Loss</strong> and becomes non-accrual:
        further interest is not recognized and the account is reported to the credit reference bureau in accordance
        with the Borrower's consent. The Lender may pursue recovery through the courts as permitted by law.
    </p>

    <div style="page-break-inside:avoid">
    <h3>6. Declarations</h3>
    <p class="txt">The Borrower confirms the information provided is true and complete and consents to the processing and
       sharing of credit information with, and reporting to, credit reference bureaus and regulatory authorities
       as required by law. The Guarantor(s), if any, jointly and severally guarantee repayment of the loan.</p>
@if($offer?->isUntouched())<p class="txt">{{ $offer->client?->full_name }} agreed to the terms of this loan on the client page of the Lender on {{ $offer->answered_at->format('d M Y, H:i') }}, signed in with a code sent to {{ $offer->phone }}. Number of the answer: {{ $offer->code }}.</p>@endif
<x-pdf.signs :people="$signers" :stamp="$stamp" />
@if($signing)<h3>For the lender</h3><x-pdf.signed :signing="$signing" />@endif
<p class="quiet">When signed by all parties, this paper is the binding loan agreement.</p>
</div>
</x-pdf.page>
