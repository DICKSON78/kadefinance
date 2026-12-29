<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1a1a1a; line-height: 1.5; }
        .header { border-bottom: 3px solid #4E5186; padding-bottom: 10px; margin-bottom: 14px; }
        .header h1 { color: #4E5186; margin: 0; font-size: 18px; }
        .header .sub { color: #555; font-size: 11px; }
        .title { text-align: center; font-size: 14px; font-weight: bold; color: #4E5186; margin: 6px 0 12px; }
        h2 { font-size: 12px; color: #4E5186; border-bottom: 1px solid #e3d5d8; padding-bottom: 3px; margin: 16px 0 8px; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; font-size: 10px; }
        th { background: #4E5186; color: #fff; }
        .left-col td, .left-col th { text-align: right; }
        .muted { color: #666; font-size: 10px; }
        .sign { margin-top: 30px; }
        .sign-box { width: 30%; display: inline-block; vertical-align: top; }
        .sign-line { border-top: 1px solid #000; margin-top: 40px; padding-top: 4px; font-size: 10px; }
        .note { background: #F3F8F7; border: 1px solid #B5D0CD; padding: 8px; font-size: 10px; color: #4E5186; margin: 8px 0; }
        .totals td { font-weight: bold; background: #F3F8F7; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $institution?->name ?? 'Microfinance Institution' }}</h1>
        <div class="sub">
            {{ $institution?->address ?? '' }}
            @if($institution?->phone) • Tel: {{ $institution->phone }}@endif
            @if($institution?->email) • {{ $institution->email }}@endif
            @if($institution?->bot_license_no) • BOT Licence: {{ $institution->bot_license_no }} @endif
        </div>
    </div>

    <div class="title">LOAN AGREEMENT</div>

    <h2>1. Parties</h2>
    <table>
        <tr><th style="width:18%">Lender</th><td colspan="3">{{ $institution?->name ?? '—' }} (hereafter "the Lender")</td></tr>
        <tr>
            <th>Borrower</th>
            <td style="width:40%">{{ $loan->client?->full_name }} ({{ $loan->client?->gender }})</td>
            <th style="width:18%">ID</th>
            <td>{{ $loan->client?->id_type }}: {{ $loan->client?->id_number }}</td>
        </tr>
        <tr><th>Address</th><td>{{ $loan->client?->address ?? '—' }}</td><th>Phone</th><td>{{ $loan->client?->phone }}</td></tr>
        @if($loan->guarantor1)
        <tr><th>Guarantor 1</th><td>{{ $loan->guarantor1?->full_name }}</td><th>ID</th><td>{{ $loan->guarantor1?->id_number }}</td></tr>
        @endif
        @if($loan->guarantor2)
        <tr><th>Guarantor 2</th><td>{{ $loan->guarantor2?->full_name }}</td><th>ID</th><td>{{ $loan->guarantor2?->id_number }}</td></tr>
        @endif
    </table>

    <h2>2. Loan Terms (BOT Reg. 39 disclosure)</h2>
    <table>
        <tr><th style="width:35%">Loan Reference</th><td>{{ $loan->loan_no }}</td></tr>
        <tr><th>Loan Product</th><td>{{ $loan->product?->name }}</td></tr>
        <tr><th>Principal Amount (TZS)</th><td>{{ number_format($loan->disbursed_amount ?? $loan->applied_amount, 2) }}</td></tr>
        <tr><th>Interest Rate</th><td>{{ $loan->rate_description }}</td></tr>
        <tr><th>Interest Rate per Year (nominal)</th><td>{{ number_format($nominalRate, 2) }}%</td></tr>
        @if($effectiveRate !== null)
        <tr><th>Effective Annual Rate (fees included)</th><td>{{ number_format($effectiveRate, 2) }}%</td></tr>
        @endif
        <tr><th>Late Payment Penalty</th><td>{{ $loan->penalty_description }}</td></tr>
        <tr><th>Tenor</th><td>{{ $loan->tenor }} {{ $loan->tenor_unit ?? 'month(s)' }}</td></tr>
        <tr><th>Disbursement Date</th><td>{{ $loan->disbursement_date?->format('d M Y') ?? '—' }}</td></tr>
        <tr><th>Maturity Date</th><td>{{ $loan->maturity_date?->format('d M Y') ?? '—' }}</td></tr>
        <tr><th>Processing Fee</th><td>TZS {{ number_format((float) $loan->processing_fee, 2) }}</td></tr>
        <tr><th>Insurance Fee</th><td>TZS {{ number_format((float) $loan->insurance_fee, 2) }}</td></tr>
        @foreach($loan->charges->whereIn('charge.collection_type', [\App\Models\Charge::AT_PAYOUT]) as $charge)
        <tr><th>{{ $charge->charge?->name }}</th><td>TZS {{ number_format((float) $charge->amount, 2) }}</td></tr>
        @endforeach
        <tr><th>Total Interest</th><td>TZS {{ number_format($loan->schedules->sum('interest'), 2) }}</td></tr>
        <tr><th>Total Repayable (TZS)</th><td>{{ number_format($loan->totalDue, 2) }}</td></tr>
        <tr><th>Collateral</th><td>
            @forelse($loan->collaterals->where('status', 'Active') as $collateral)
                {{ $collateral->type?->name }}: {{ $collateral->description }} (TZS {{ number_format($collateral->value) }})@if(! $loop->last)<br>@endif
            @empty
                None
            @endforelse
        </td></tr>
        @if($loan->coBorrowers->isNotEmpty())<tr><th>Borrowing Together</th><td>{{ $loan->coBorrowers->pluck('full_name')->implode(', ') }}. Each of them owes the whole loan.</td></tr>@endif
        <tr><th>Purpose of Loan</th><td>{{ $loan->purpose ?? '—' }}</td></tr>
    </table>

    <div class="note">
        The complete repayment schedule is shown in Section 3. The
        Borrower acknowledges they have received a copy of this agreement and the repayment schedule.
    </div>

    <h2>3. Repayment Schedule</h2>
    <table>
        <tr><th style="width:6%">#</th><th>Due Date</th><th style="text-align:right">Principal</th><th style="text-align:right">Interest</th><th style="text-align:right">Fees</th><th style="text-align:right">Total</th><th style="text-align:right">Balance</th></tr>
        @foreach($loan->schedules as $s)
            <tr>
                <td>{{ $s->installment_no }}</td>
                <td>{{ $s->due_date?->format('d M Y') }}</td>
                <td style="text-align:right">{{ number_format($s->principal, 2) }}</td>
                <td style="text-align:right">{{ number_format($s->interest, 2) }}</td>
                <td style="text-align:right">{{ number_format($s->fees, 2) }}</td>
                <td style="text-align:right">{{ number_format($s->total, 2) }}</td>
                <td style="text-align:right">{{ number_format($s->balance, 2) }}</td>
            </tr>
        @endforeach
        <tr class="totals">
            <td colspan="2">TOTAL</td>
            <td style="text-align:right">{{ number_format($loan->schedules->sum('principal'), 2) }}</td>
            <td style="text-align:right">{{ number_format($loan->schedules->sum('interest'), 2) }}</td>
            <td style="text-align:right">{{ number_format($loan->schedules->sum('fees'), 2) }}</td>
            <td style="text-align:right">{{ number_format($loan->schedules->sum('total'), 2) }}</td>
            <td></td>
        </tr>
    </table>

    <h2>4. Borrower Rights and Protections</h2>
    <ul>
        <li>The Borrower has the right to a written copy of this agreement and repayment schedule (BOT Reg. 39).</li>
        <li>All fees, charges and the interest method were disclosed before disbursement; no other charge shall be imposed unless agreed in writing.</li>
        <li>The Borrower may repay the loan early in full or in part; the Lender shall not impose a penalty for prepayment. If the loan is repaid in full early, no interest is charged for the remaining period (Reg. 42).</li>
        <li>Each payment settles interest due first, then fees and penalties, then principal (Reg. 42).</li>
        <li>Any complaint may be lodged with the Lender's client-complaints process, and unresolved complaints may be escalated to the Bank of Tanzania.</li>
        <li>The Lender shall not require or seize the Borrower's identification document, passbook or similar items as collateral.</li>
        <li>This loan is non-deposit-secured unless expressly agreed otherwise.</li>
    </ul>

    <h2>5. Default and Consequences</h2>
    <p>
        If any installment is unpaid by its due date, penalties accrue per the product terms (Section 2). A loan
        past due by <strong>90 days or more</strong> is classified <strong>Loss</strong> and becomes non-accrual:
        further interest is not recognized and the account is reported to the credit reference bureau in accordance
        with the Borrower's consent. The Lender may pursue recovery through the courts as permitted by law.
    </p>

    <h2>6. Declarations</h2>
    <p>The Borrower confirms the information provided is true and complete and consents to the processing and
       sharing of credit information with, and reporting to, credit reference bureaus and regulatory authorities
       as required by law. The Guarantor(s), if any, jointly and severally guarantee repayment of the loan.</p>

    <div class="sign">
        <div class="sign-box">
            <div class="sign-line">Borrower Signature &amp; Date</div>
            <p class="muted">{{ $loan->client?->full_name }}</p>
        </div>
        @foreach($loan->coBorrowers as $person)
        <div class="sign-box" style="margin-left:4%">
            <div class="sign-line">Co-borrower Signature &amp; Date</div>
            <p class="muted">{{ $person->full_name }}</p>
        </div>
        @endforeach
        <div class="sign-box" style="margin-left:4%">
            <div class="sign-line">Guarantor Signature &amp; Date</div>
            <p class="muted">{{ $loan->guarantor1?->full_name ?? 'N/A' }}</p>
        </div>
        <div class="sign-box" style="margin-left:4%">
            <div class="sign-line">Lender Representative</div>
            <p class="muted">{{ $loan->loanOfficer?->name ?? $loan->approved_by ? 'Authorized Officer' : '' }}</p>
        </div>
    </div>

    <p class="muted" style="margin-top:16px">
        Generated by {{ $institution?->name ?? 'FedhaDesk' }} on {{ now()->format('d M Y H:i') }}.
        This document is generated electronically and, when signed by all parties, constitutes the binding loan agreement.
    </p>
</body>
</html>