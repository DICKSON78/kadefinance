@php $n = fn ($amount) => number_format((float) $amount, 2); @endphp
<x-pdf.page title="Fixed deposit certificate" :number="$deposit->deposit_no" :badge="$deposit->status === 'Active' ? null : $deposit->status" :institution="$deposit->institution" :meta="['Begins' => $deposit->start_date->format('d M Y'), 'Ends' => $deposit->maturity_date->format('d M Y')]">
<p class="txt">We hold the money below for <b>{{ $deposit->client?->full_name }}</b> ({{ $deposit->client?->client_no }}), and will pay it with its interest on the last day.</p>
<table class="kpi" style="margin-top:5mm"><tr>
    <td><span>Amount held</span><b>{{ $n($deposit->principal_amount) }}</b></td><td><span>Rate</span><b>{{ (float) $deposit->interest_rate }}%</b><p>a year, fixed to the end</p></td>
    <td><span>For</span><b>{{ number_format($deposit->tenor_days) }} days</b></td><td><span>On {{ $deposit->maturity_date->format('d M Y') }}</span><b>{{ $n((float) $deposit->maturity_amount - $tax) }}</b><p>{{ $tax > 0 ? 'after tax' : 'no tax to take' }}</p></td>
</tr></table>
<table class="cols"><tr>
    <td class="cl"><h3>What it earns (TZS)</h3><table class="led"><tr><td>Amount held</td><td class="am">{{ $n($deposit->principal_amount) }}</td></tr><tr><td>Interest</td><td class="am">{{ $n($deposit->expected_interest) }}</td></tr>@if($tax > 0)<tr><td>Tax on interest</td><td class="am">-{{ $n($tax) }}</td></tr>@endif<tr class="tot"><td>YOU GET</td><td class="am"><div>{{ $n((float) $deposit->principal_amount + (float) $deposit->expected_interest - $tax) }}</div></td></tr></table></td><td class="cg"></td>
    <td class="cr"><h3>Conditions</h3><div class="txt"><ul>
        <li>Interest is paid: {{ mb_strtolower(\App\Models\FixedDeposit::INTEREST_EVERY[$deposit->interest_every ?? 'end'] ?? 'At the end') }}.</li>
        <li>On the last day: {{ mb_strtolower(\App\Models\FixedDeposit::AT_MATURITY[$deposit->at_maturity ?? 'wait'] ?? 'Wait for the client') }}{{ $deposit->savingsAccount ? ', account '.$deposit->savingsAccount->account_no : '' }}.</li>
        <li>@if((float) $deposit->early_cut > 0)Closed before the last day, the rate is {{ (float) $deposit->early_cut }} points lower{{ $deposit->early_rate === 'held' ? ', counted on the rate of the days it was held' : '' }}.@else Closed before the last day, interest is paid for the days held.{{ $deposit->early_cut === null ? ' A fee may be taken from that interest.' : '' }}@endif</li>
        <li>This certificate cannot be given or sold to somebody else.</li>
    </ul></div></td>
</tr></table>
<x-pdf.signs :people="[['Owner of the deposit', $deposit->client?->full_name], ['For the institution', $deposit->institution?->name, true]]" :stamp="\App\Services\Stamp::onPaper($deposit->institution)" />
</x-pdf.page>
