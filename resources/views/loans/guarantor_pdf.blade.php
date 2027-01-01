@php
    use App\Support\Money;
    $amount = (float) ($loan->disbursed_amount ?: ($loan->approved_amount ?? $loan->applied_amount));
    $given = $loan->disbursement_date; $client = $loan->client; $lender = $institution?->name ?? 'The Lender';
    $b = fn ($text): string => '<b>'.e($text).'</b>';
    $person = fn ($one): string => e(implode(', ', array_filter([trim($one->id_type.' '.$one->id_number) ? 'holder of '.trim($one->id_type.' '.$one->id_number) : null, $one->address ? 'of '.$one->address : null, $one->phone ? 'telephone '.$one->phone : null])));
    $granted = $given ? 'granted on '.$given->format('d F Y') : ($loan->approval_date ? 'approved on '.$loan->approval_date->format('d F Y').' and not paid out yet' : 'not granted yet');
    $clauses = [
        'The loan that is guaranteed' => [
            'The Lender lends '.$b($client?->full_name).' (“the Borrower”) '.$b('TZS '.number_format($amount, 2)).' ('.e(Money::words($amount)).') under loan number '.$b($loan->loan_no).' (“the Loan”), '.e($granted).'.',
            'The Loan bears interest at '.$b($loan->rate_description).' and is repaid in '.$b($loan->tenor.' '.($loan->tenor_unit ?? 'months')).'.',
        ],
        'What the Guarantor answers for' => [
            'If the Borrower does not pay, the Lender may ask the Guarantor to pay what is owed on the Loan: principal, interest, fees and late charges.',
            'The liability of the Guarantor ends when the Loan is repaid in full.',
        ],
        'Rights of the Guarantor' => [
            'The Guarantor may ask the Lender at any time how much is still owed on the Loan.',
            'The Guarantor shall not sign if something here is not clear, and may ask for an explanation or advice first.',
            'The Guarantor is given a copy of this paper.',
        ],
        'Declaration' => ['I, '.$b($guarantor->full_name).', have read this paper, or it was read to me in a language I understand. I agree to guarantee the Loan, and I have received a copy.'],
    ];
@endphp
<x-pdf.contract title="Guarantee agreement" :number="$loan->loan_no" :institution="$institution" :lines="array_filter([$institution?->bot_license_no ? 'BOT Licence: '.$institution->bot_license_no : null])" :draft="$loan->status === 'Pending' ? 'DRAFT' : null" :initials="['Guarantor', 'Lender']">
<p class="made">This Guarantee is given on ........................................</p>
<p class="mid">BY</p>
<table class="who"><tr><td class="n">(1)</td><td>{!! $b($guarantor->full_name) !!}{!! $person($guarantor) ? ', '.$person($guarantor) : '' !!} (“the Guarantor”);</td><td class="f" rowspan="3"><x-pdf.face :src="$face" /></td></tr>
<tr><td colspan="2" class="mid" style="text-align:center">TO</td></tr>
<tr><td class="n">(2)</td><td>{!! $b($lender) !!}{{ implode('', array_map(fn ($one) => ', '.$one, array_filter([$institution?->address ? 'of '.$institution->address : null, $institution?->phone, $institution?->email]))) }} (“the Lender”).</td></tr></table>
<x-pdf.clauses :clauses="$clauses" />
<div style="page-break-inside:avoid"><h3>Signatures</h3>
<x-pdf.sign-here as="the Guarantor" :name="$guarantor->full_name" :about="trim($guarantor->id_type.' '.$guarantor->id_number)" /></div>
<x-pdf.sign-here as="a witness" :asks="['Name', 'Signature', 'Date']" />
<x-pdf.sign-here as="a person who may sign for the Lender" :name="$lender" :stamp="$stamp" :asks="['Name', 'Position', 'Signature', 'Date']" />
<p class="quiet">Given under regulation 55 of the Microfinance (Non-Deposit Taking Microfinance Service Providers) Regulations, GN 679 of 2019.</p>
</x-pdf.contract>
