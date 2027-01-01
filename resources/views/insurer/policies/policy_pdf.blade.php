@php
    use App\Models\Insurance\Claim; use App\Models\Insurance\Product; use App\Services\Insurance\Rating; use App\Support\Money;
    $product = $policy->product; $customer = $policy->customer; $items = $policy->items->whereNull('removed_on');
    $names = Product::ITEMS[$product->class] ?? ['Item', 'Number or address']; $company = $institution?->name ?? 'The Company';
    $b = fn ($text): string => '<b>'.e($text).'</b>';
    $list = fn (?string $text): string => ($lines = array_filter(array_map('trim', explode("\n", (string) $text)))) ? '<ul>'.implode('', array_map(fn (string $line): string => '<li>'.e($line).'</li>', $lines)).'</ul>' : '';
    $plan = $policy->instalmentPlan;
    $clauses = [
        'The cover' => [
            'The Company insures what is listed in Schedule 1 under '.$b($product->name).' ('.e($product->class).'), for a total of '.$b('TZS '.number_format($policy->sum_insured, 2)).' ('.e(Money::words($policy->sum_insured)).').',
            'The cover runs from '.$b($policy->starts_on->format('d F Y').', 00:00').' to '.$b($policy->ends_on->format('d F Y').', 24:00').'.',
            $product->covers ? 'The Company covers:'.$list($product->covers) : null,
        ],
        'What is not covered' => [$product->exclusions ? 'The Company does not cover:'.$list($product->exclusions) : null],
        'Premium' => [
            'The Insured pays '.$b('TZS '.number_format($money['total'], 2)).' ('.e(Money::words($money['total'])).'), as it is counted in Schedule 2.',
            $plan->count() > 1 ? 'It is paid in '.$b($plan->count().' payments').', on the dates of Schedule 2.' : null,
        ],
        'The part of a loss the Insured carries' => ['The Insured carries '.$b(Rating::percent($product->excess_rate).' of the loss').', and at least '.$b('TZS '.number_format($product->excess_min)).'.'],
        'When there is a loss' => ['The Insured tells the Company of a loss at once, and in writing within '.$b(Claim::REPORT_DAYS.' days').'.'],
        'Beneficiaries' => [$policy->beneficiaries->isNotEmpty() ? 'What falls due on a death is paid to:<ul>'.$policy->beneficiaries->map(fn ($one): string => '<li>'.e($one->name.', '.$one->relationship).', '.Rating::percent($one->share).'</li>')->implode('').'</ul>' : null],
        'General' => ['The Schedules are part of this Policy.', 'This Policy is governed by the laws of the United Republic of Tanzania.'],
    ];
@endphp
<x-pdf.contract title="Policy of insurance" :number="$policy->policy_no" :institution="$institution" :draft="$policy->status === 'Cancelled' ? 'CANCELLED' : null" :initials="['Insured', 'Company']">
<p class="made">This Policy is issued on {!! $b(($policy->issued_at ?? $policy->created_at)->format('d F Y')) !!}</p>
<p class="mid">BETWEEN</p>
<table class="who"><tr><td class="n">(1)</td><td>{!! $b($company) !!}{{ $institution?->address ? ', of '.$institution->address : '' }} (“the Company”);</td></tr></table>
<p class="mid">AND</p>
<table class="who"><tr><td class="n">(2)</td><td>{!! $b($customer->name) !!}{{ implode('', array_map(fn ($one) => ', '.$one, array_filter(['customer '.$customer->customer_no, $customer->location ? 'of '.$customer->location : null, $customer->phone ? 'telephone '.$customer->phone : null]))) }} (“the Insured”).</td></tr></table>
<p class="mid">WHEREAS</p>
<table class="who"><tr><td>The Insured asked the Company for insurance{{ $policy->intermediary ? ' through '.$policy->intermediary->name : '' }}, and agreed to pay the premium. The Company agrees to insure on these terms.</td></tr></table>
@if($policy->status === 'Cancelled')<p class="made" style="text-align:center"><b>This Policy was cancelled from {{ $policy->cancelled_on?->format('d F Y') }}.</b></p>@endif
<x-pdf.clauses :clauses="$clauses" />
<div style="page-break-inside:avoid"><h3>Signatures</h3>
<x-pdf.sign-here as="the Insured" :name="$customer->name" :about="$customer->customer_no" />
<x-pdf.sign-here as="a person who may sign for the Company" :name="$company" :stamp="$stamp" :asks="['Name', 'Position', 'Signature', 'Date']" /></div>

<h2 class="part">Schedule 1</h2><p class="part-of">What is insured</p>
@include('insurer.policies._items_pdf')
<h2 class="part {{ $items->count() + $plan->count() <= 16 ? 'stays' : '' }}">Schedule 2</h2><p class="part-of">The premium, in Tanzanian shillings</p>
<table class="terms">@foreach(['Premium' => $money['premium'], 'VAT' => $money['vat'], 'Insurance levy' => $money['levy'], 'Stamp duty' => $money['stamp_duty']] as $label => $amount)<tr><td class="k">{{ $label }}</td><td style="text-align:right">{{ number_format($amount, 2) }}</td></tr>@endforeach
<tr class="sum"><td class="k" style="color:#000">Total</td><td style="text-align:right">{{ number_format($money['total'], 2) }}</td></tr></table>
@if($plan->count() > 1)<h3>Payments</h3><table class="itm"><thead><tr><th>No.</th><th>Due on</th><th class="r">To pay</th></tr></thead><tbody>@foreach($plan as $row)<tr><td>{{ $loop->iteration }}</td><td>{{ $row->due_on->format('d M Y') }}</td><td class="r">{{ number_format($row->amount, 2) }}</td></tr>@endforeach</tbody></table>@endif
</x-pdf.contract>
