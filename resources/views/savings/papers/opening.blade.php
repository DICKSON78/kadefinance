@php
    $n = fn ($amount) => number_format((float) $amount);
    $product = $account->product; $client = $account->client;
    $posted = ['monthly' => 'every month', 'quarterly' => 'every three months', 'annually' => 'every year'][$product->interest_posting_frequency ?? 'monthly'] ?? 'every month';
    $dormant = (int) ($product->dormant_days ?: \App\Models\SavingsAccount::DORMANT_DAYS);
    $times = ['monthly' => 12, 'quarterly' => 4, 'annually' => 1][$product->interest_posting_frequency ?? 'monthly'] ?? 12;
    $yield = round(((1 + (float) $product->interest_rate / 100 / $times) ** $times - 1) * 100, 2);
    $signers = collect($account->signers())->values();
@endphp
<x-pdf.page title="Account opening form" :number="$account->account_no" :institution="$account->institution" :meta="['Opened' => ($account->opened_at ?? $account->created_at)->format('d M Y'), 'Branch' => $account->branch?->name]">
<table class="faced"><tr><td><table class="itm"><tbody>
    <tr><th style="width:32%">Account of</th><td><b>{{ $account->ownerName() }}</b></td></tr>
    <tr><th>Kind of account</th><td>{{ \App\Models\SavingsAccount::KINDS[$account->kind] }}{{ $account->group ? ', '.$account->group->name : '' }}</td></tr>
    <tr><th>{{ $account->kind === 'minor' ? 'Child' : 'Client' }}</th><td>{{ $client?->full_name }}, {{ $client?->client_no }}</td></tr>
    <tr><th>ID number</th><td>{{ trim(str_replace('_', ' ', (string) $client?->id_type).' '.$client?->id_number) }}</td></tr>
    <tr><th>Phone</th><td>{{ $client?->phone }}</td></tr>
    <tr><th>Address</th><td>{{ implode(', ', array_filter([$client?->address, $client?->ward?->name, $client?->district?->name, $client?->region?->name])) }}</td></tr>
    <tr><th>Product</th><td>{{ $product->name }}</td></tr>
</tbody></table></td><td class="f"><x-pdf.face :src="\App\Services\LoanPapers::face($client)" /></td></tr></table>
@if($account->people->isNotEmpty())
<h3>People of the account</h3>
<table class="itm"><thead><tr><th>Name</th><th>Part</th><th>ID number</th><th>Phone</th><th>Signs</th></tr></thead><tbody>
@foreach($account->people as $one)<tr><td>{{ $one->full_name }}</td><td>{{ \App\Models\SavingsPerson::ROLES[$one->role] ?? $one->role }}{{ $one->relationship ? ', '.$one->relationship : '' }}</td><td>{{ $one->id_number }}</td><td>{{ $one->phone }}</td><td>{{ $one->may_sign ? 'Yes' : 'No' }}</td></tr>@endforeach
</tbody></table><p class="quiet">Signatures needed when money leaves: {{ $account->signs_needed }}.</p>
@endif
<h3>Who gets the money if the client dies</h3>
<table class="itm"><thead><tr><th>Name</th><th>Relation</th><th>ID number</th><th>Phone</th><th class="r">Share</th></tr></thead><tbody>
@forelse($heirs as $heir)<tr><td>{{ $heir->full_name }}</td><td>{{ $heir->relationship }}</td><td>{{ $heir->id_number }}</td><td>{{ $heir->phone }}</td><td class="r">{{ (float) $heir->heir_share }}%</td></tr>
@empty @for($i = 0; $i < 3; $i++)<tr><td>&nbsp;</td><td></td><td></td><td></td><td class="r">%</td></tr>@endfor @endforelse
</tbody></table>
<h3>Interest and conditions</h3>
<table class="itm"><tbody>
    <tr><th style="width:32%">Interest</th><td><b>{{ (float) $product->interest_rate }}% a year.</b> With the interest left in, that is {{ $yield }}% after a year. It begins on the day the money comes in. The rate may change. If it goes down you are told at least {{ \App\Services\SavingsService::NOTICE_DAYS }} days before, and it never changes days that have passed.</td></tr>
    <tr><th>How it is counted</th><td>Every day, on the balance at the end of the day{{ (float) $product->min_balance_for_interest > 0 ? ', when it is TZS '.$n($product->min_balance_for_interest).' or more' : '' }}. It is paid into the account {{ $posted }}.</td></tr>
    <tr><th>Tax on interest</th><td>{{ $taxRate > 0 ? (float) $taxRate.'% is taken from interest and sent to the Tanzania Revenue Authority.' : 'None is taken.' }}</td></tr>
    <tr><th>Lowest amounts</th><td>Balance to keep TZS {{ $n($product->min_balance) }}. One deposit TZS {{ $n($product->min_deposit) }}. One withdrawal TZS {{ $n($product->min_withdrawal) }}.</td></tr>
    <tr><th>Limits on withdrawals</th><td>{{ implode(' ', array_filter([
        (float) $product->max_withdrawal_per_day > 0 ? 'At most TZS '.$n($product->max_withdrawal_per_day).' a day.' : null,
        (int) $product->withdrawal_limit_count > 0 ? 'At most '.$product->withdrawal_limit_count.' withdrawals a day.' : null,
        (int) $product->lock_in_period_days > 0 ? 'No withdrawal in the first '.$product->lock_in_period_days.' days.' : null,
        $product->is_compulsory ? 'These savings come with a loan and are given back when the loan is paid.' : null,
    ])) ?: 'None.' }}</td></tr>
    <tr><th>Fees</th><td>@forelse($charges as $charge){{ $charge->name }}: {{ $charge->charge_type === 'percentage' ? (float) $charge->percentage.'%' : 'TZS '.$n($charge->amount) }}, {{ mb_strtolower(\App\Models\Charge::WHEN[$charge->collection_type] ?? '') }}.<br>@empty None. @endforelse</td></tr>
    <tr><th>An account not used</th><td>After {{ \App\Models\SavingsAccount::INACTIVE_MONTHS }} months it is inactive, and after {{ number_format($dormant) }} days dormant. No fees are taken from it then. To use it again, come with your ID.</td></tr>
    <tr><th>Closing</th><td>You may close the account when you want{{ $product->is_compulsory ? ', once the loan is paid' : '' }}. You get the balance with interest up to that day.</td></tr>
</tbody></table>
<p class="txt" style="margin-top:4mm">I have read these conditions, or they were read to me, and I agree. What I wrote here is true, and the money I will save comes from lawful work.</p>
<x-pdf.signs :people="[...$signers->map(fn ($name) => ['Signature', $name])->all(), ['For the institution', $account->institution?->name, true]]" :stamp="\App\Services\Stamp::onPaper($account->institution)" />
</x-pdf.page>
