@php
    use App\Models\Charge;
    use App\Support\Money;
    $client = $loan->client; $lender = $institution?->name ?? 'The Lender';
    $b = fn ($text): string => '<b>'.e($text).'</b>';
    $tzs = fn ($amount): string => 'TZS '.number_format((float) $amount, 2);
    $money = fn ($amount): string => $b($tzs($amount)).' ('.e(Money::words($amount)).')';
    $person = fn ($one): string => e(implode(', ', array_filter([trim($one->id_type.' '.$one->id_number) ? 'holder of '.trim($one->id_type.' '.$one->id_number) : null, $one->address ? 'of '.$one->address : null, $one->phone ? 'telephone '.$one->phone : null])));
    $guarantors = collect([$loan->guarantor1, $loan->guarantor2])->filter()->values();
    $together = $loan->coBorrowers;
    $held = $loan->collaterals->where('status', 'Active');
    $rows = $loan->schedules; $last = $loan->maturity_date ?? $rows->last()?->due_date;
    $total = $loan->disbursement_date ? $loan->totalDue : $rows->sum('total');
    $made = $loan->disbursement_date ?? $loan->approval_date;
    $parts = ['interest' => 'interest', 'fees' => 'fees', 'penalty' => 'late charges', 'principal' => 'principal'];
    $say = fn (?string $order): string => collect($order ? explode(',', $order) : \App\Services\RepaymentService::PARTS)->map(fn (string $part) => $parts[trim($part)] ?? $part)->join(', then ');
    $early = (float) $loan->prepay_pct > 0
        ? 'The Borrower may repay the loan early, in full or in part. The Lender charges '.e(number_format((float) $loan->prepay_pct, 2)).'% of the principal that is paid before it is due.'
        : 'The Borrower may repay the loan early, in full or in part, and the Lender shall not charge a penalty for it.';

    $clauses = [
        'The loan' => [
            'The Lender lends the Borrower '.$money($principal).' (“the Loan”)'.($loan->purpose ? ', to be used for: '.e($loan->purpose) : '').'.',
            $loan->isForeign() ? 'The Loan is '.$b($loan->say($principal, $loan->rateAtPayout())).'. The Borrower owes the Loan, its interest and its charges in '.e($loan->currency).'. The principal and fees are at 1 '.e($loan->currency).' = '.$tzs($loan->rateAtPayout()).' and the installments at '.number_format((float) $loan->fx_rate, 2).'; what is unpaid follows the exchange rate of the day it is paid.' : null,
            $loan->givesGoods() ? 'The Loan does not reach the Borrower as money. It buys the goods listed in Schedule 1 from '.e($loan->vendor?->name).'. The Lender pays the seller '.$tzs($principal - $loan->deductions()).', and the Borrower pays the rest.' : null,
            $loan->disbursement_date ? 'The Loan was paid out on '.$b($loan->disbursement_date->format('d F Y')).'.' : 'The Loan is not paid out yet. The dates in this Agreement are as if it were paid out on '.e(today()->format('d F Y')).'.',
        ],
        'Interest and charges' => [
            'The Loan bears interest at '.$b($loan->rate_description).'. The rate of a year, every fee and the whole cost of the Loan are written in Schedule 1.',
            'All fees, charges and the way interest is counted were disclosed to the Borrower before the Loan was paid out. No other charge shall be made unless it is agreed in writing.',
        ],
        'Repayment' => [
            'The Borrower shall repay '.$money($total).' in '.$b($rows->count().' '.Str::plural('installment', $rows->count())).', on the dates and in the amounts of Schedule 2'.($last ? '. The last one is due on '.$b($last->format('d F Y')) : '').'.',
            'Each payment settles '.e($say($loan->pay_order)).'.'.($loan->pay_order_late && $loan->pay_order_late !== $loan->pay_order ? ' When the Loan is long overdue, each payment settles '.e($say($loan->pay_order_late)).'.' : ''),
            $early.' When the whole Loan is repaid early, no interest is charged for the time that remains.',
        ],
        'Late payment and default' => [
            'If an installment is not paid by its due date'.($loan->penalty_grace_days > 0 ? ' and '.(int) $loan->penalty_grace_days.' more days have passed' : '').', a late charge applies: '.$b($loan->penalty_description).'.',
            'A loan that is late by '.$b('90 days or more').' is classified as a loss. No further interest is counted as income on it, and it is reported to the credit reference bureau as the Borrower consented.',
            'The Lender may pursue recovery through the courts as permitted by law. '.e($limits['recovery_costs']),
        ],
        'Security' => $held->isEmpty() ? [] : [
            'These items secure the Loan until it is repaid in full:<ul>'.$held->map(fn ($item): string => '<li>'.e($item->type?->name.': '.$item->description).', valued at '.$tzs($item->value).'</li>')->implode('').'</ul>',
            'While the Loan runs, the Borrower shall not sell the items, give them away or pledge them to somebody else without the written consent of the Lender.',
            'If the Loan is not paid, the Lender may sell the items after a written demand: '.$b($limits['notice_days'].' days').' after it, or '.$b('sixty days').' for mortgaged property. An independent registered valuer values them first, and what remains after the Loan and the costs belongs to the Borrower.',
        ],
        'Borrowers together' => $together->isEmpty() ? [] : ['Each of the Borrowers owes the whole Loan, and the Lender may ask any one of them for all of it.'],
        'Guarantee' => $guarantors->isEmpty() ? [] : ['The '.Str::plural('Guarantor', $guarantors->count()).($guarantors->count() > 1 ? ', jointly and severally, guarantee' : ' guarantees').' the repayment of the Loan, its interest, fees and late charges. The guarantee ends when the Loan is repaid in full.'],
        'Rights of the Borrower' => [
            'The Borrower has the right to a written copy of this Agreement and of its Schedules, and confirms having received them.',
            'The Lender shall not take or keep the Borrower’s identification document, passbook or a similar item as collateral.',
            'The Borrower may complain to the Lender. A complaint that is not settled may be taken to the Bank of Tanzania.',
        ],
        'Declarations' => [
            'The Borrower confirms that the information given to the Lender is true and complete.',
            'The Borrower consents to the processing of their credit information, and to its being shared with credit reference bureaus and regulatory authorities as the law requires.',
            $offer?->isUntouched() ? e("{$offer->client?->full_name} agreed to the terms of this Loan on the client page of the Lender on {$offer->answered_at->format('d F Y, H:i')}, signed in with a code sent to {$offer->phone}. Number of the answer: {$offer->code}.") : null,
        ],
        'General' => [
            'The Schedules are part of this Agreement. A change to it is valid only in writing and signed by the parties.',
            'This Agreement is governed by the laws of the United Republic of Tanzania.',
        ],
    ];

    $facts = array_filter([
        'Loan number' => $loan->loan_no, 'Product' => $loan->product?->name, 'Principal' => $tzs($principal),
        'Interest' => $loan->rate_description, 'Interest rate of a year (nominal)' => number_format($nominalRate, 2).'%',
        'Effective rate of a year, fees included' => $effectiveRate !== null ? number_format($effectiveRate, 2).'%' : null,
        'Time to repay' => $loan->tenor.' '.($loan->tenor_unit ?? 'months'), 'Paid out on' => $loan->disbursement_date?->format('d F Y') ?? 'Not paid out yet', 'Ends on' => $last?->format('d F Y'),
        'Processing fee' => $tzs($loan->processing_fee), 'Insurance fee' => $tzs($loan->insurance_fee),
        ...$loan->charges->where('charge.collection_type', Charge::AT_PAYOUT)->mapWithKeys(fn ($one): array => [(string) $one->charge?->name => $tzs($one->amount)])->all(),
        'Security deposit, given back' => (float) $loan->security_deposit > 0 ? $tzs($loan->security_deposit) : null,
        'Late charge' => $loan->penalty_description,
        'Goods on this Loan' => $loan->givesGoods() ? $loan->goods->map(fn ($good): string => $good->quantity.' x '.$good->description.($good->serial_no ? ' ('.$good->serial_no.')' : '').', '.$tzs($good->total()))->implode('; ') : null,
        'Total interest' => $tzs($rows->sum('interest')),
    ], filled(...));
@endphp
<x-pdf.contract title="Loan agreement" :number="$loan->loan_no" :institution="$institution" :lines="array_filter([$institution?->bot_license_no ? 'BOT Licence: '.$institution->bot_license_no : null])" :draft="$loan->status === 'Pending' ? 'DRAFT' : null" :initials="['Borrower', 'Lender']">
<p class="made">This Loan Agreement (“the Agreement”) is made on {!! $made ? $b($made->format('d F Y')) : '........................................' !!}</p>
<p class="mid">BETWEEN</p>
<table class="who"><tr><td class="n">(1)</td><td colspan="2">{!! $b($lender) !!}{{ $institution?->address ? ', of '.$institution->address : '' }} (“the Lender”), of the one part;</td></tr></table>
<p class="mid">AND</p>
@php
    $sides = collect([[$client, $together->isEmpty() ? '“the Borrower”' : 'together with the next, “the Borrower”']])
        ->concat($together->map(fn ($one): array => [$one, '“the Borrower” as well']))
        ->concat($guarantors->map(fn ($one, int $at): array => [$one, $guarantors->count() > 1 ? '“Guarantor '.($at + 1).'”' : '“the Guarantor”']));
@endphp
<table class="who">@foreach($sides as [$one, $called])<tr><td class="n">({{ $loop->iteration + 1 }})</td><td>{!! $b($one?->full_name) !!}{!! $one && $person($one) ? ', '.$person($one) : '' !!} ({{ $called }}){{ $loop->last ? ($loop->first ? ', of the other part.' : '.') : ';' }}</td>@if($loop->first)<td class="f" rowspan="{{ max(3, $sides->count()) }}"><x-pdf.face :src="$face" /></td>@endif</tr>@endforeach
@for($i = $sides->count(); $i < 3; $i++)<tr><td class="n"></td><td></td></tr>@endfor</table>
<p class="mid">WHEREAS</p>
<table class="who"><tr><td class="n">(A)</td><td style="padding-bottom:1.6mm">The Borrower asked the Lender for a loan, and the Lender agreed to give it on the terms of this Agreement;</td></tr>
<tr><td class="n">(B)</td><td>The Borrower was told the full cost of the loan before signing, and agrees to repay it.</td></tr></table>
<p class="mid" style="margin-bottom:0">NOW THE PARTIES AGREE AS FOLLOWS</p>
<x-pdf.clauses :clauses="$clauses" />
<div style="page-break-inside:avoid"><h3>Signatures</h3>
<p style="margin-bottom:3mm">The parties have read this Agreement, or it was read to them in a language they understand, and they sign it of their own will.</p>
<x-pdf.sign-here as="the Borrower" :name="$client?->full_name" :about="trim($client?->id_type.' '.$client?->id_number)" /></div>
@foreach($together as $one)<x-pdf.sign-here as="the Borrower" :name="$one->full_name" :about="trim($one->id_type.' '.$one->id_number)" />@endforeach
@foreach($guarantors as $one)<x-pdf.sign-here :as="$guarantors->count() > 1 ? 'Guarantor '.$loop->iteration : 'the Guarantor'" :name="$one->full_name" :about="trim($one->id_type.' '.$one->id_number)" />@endforeach
<x-pdf.sign-here as="a witness" :asks="['Name', 'Signature', 'Date']" />
@if($signing)<div style="page-break-inside:avoid;border-top:.2mm solid #999;padding-top:3mm">Signed for the Lender<br><b>{{ $lender }}</b><x-pdf.signed :signing="$signing" /></div>
@else<x-pdf.sign-here as="a person who may sign for the Lender" :name="$lender" :stamp="$stamp" :asks="['Name', 'Position', 'Signature', 'Date']" />@endif

<h2 class="part">Schedule 1</h2><p class="part-of">The terms and the whole cost of the Loan, disclosed under regulation 39</p>
<table class="terms">@foreach($facts as $label => $value)<tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>@endforeach
<tr class="sum"><td class="k" style="color:#000">Total to repay</td><td>{{ $tzs($total) }}</td></tr></table>

<h2 class="part {{ $rows->count() <= 12 ? 'stays' : '' }}">Schedule 2</h2><p class="part-of">The installments, in Tanzanian shillings</p>
<table class="itm"><thead><tr><th style="width:7%">No.</th><th>Due on</th><th class="r">Principal</th><th class="r">Interest</th><th class="r">Fees</th><th class="r">To pay</th><th class="r">Left after it</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row->installment_no }}</td><td style="white-space:nowrap">{{ $row->due_date?->format('d M Y') }}</td><td class="r">{{ number_format($row->principal, 2) }}</td><td class="r">{{ number_format($row->interest, 2) }}</td><td class="r">{{ number_format($row->fees, 2) }}</td><td class="r"><b>{{ number_format($row->total, 2) }}</b></td><td class="r">{{ number_format($rows->where('installment_no', '>', $row->installment_no)->sum('total'), 2) }}</td></tr>
@endforeach
<tr class="sub"><td colspan="2">Total</td><td class="r">{{ number_format($rows->sum('principal'), 2) }}</td><td class="r">{{ number_format($rows->sum('interest'), 2) }}</td><td class="r">{{ number_format($rows->sum('fees'), 2) }}</td><td class="r">{{ number_format($rows->sum('total'), 2) }}</td><td></td></tr>
</tbody></table>
</x-pdf.contract>
