@php $n = fn ($value) => number_format((float) $value); $config = $group->config; @endphp
<x-pdf.page title="VICOBA cycle report" :number="$group->name.' ('.$group->code.')'" :badge="'Cycle '.$cycle" size="A4 landscape" :institution="$institution" :meta="['Meetings on' => $config['meeting_day'], 'Currency' => 'TZS', 'Date' => now()->format('d M Y')]">
<table class="kpi"><tr>
    <td><span>Members</span><b>{{ $summary['active_members'] }} of {{ $summary['members'] }}</b><p>Active now, {{ $summary['meetings'] }} meetings held</p></td>
    <td><span>Shares collected</span><b>{{ $n($summary['shares']) }}</b><p>At the meetings of the cycle</p></td>
    <td><span>Lent to members</span><b>{{ $n($summary['disbursed']) }}</b><p>{{ $n($summary['repayments']) }} paid back</p></td>
    <td><span>Still owed</span><b>{{ $n($summary['open_balance']) }}</b><p>On {{ $summary['open_loans'] }} loans, late {{ $n($summary['arrears']) }}</p></td>
</tr></table>
<table class="cols"><tr>
    <td class="cl"><h3>Money at the meetings</h3><table class="led">@foreach(['Social fund contributions' => 'social', 'Fines collected' => 'fines', 'Cash in' => 'cash_in', 'Cash out' => 'cash_out'] as $label => $key)<tr><td>{{ $label }}</td><td class="am">{{ $n($summary[$key]) }}</td></tr>@endforeach</table></td><td class="cg"></td>
    <td class="cr"><h3>In the funds now</h3><table class="led"><tr><td>Loan fund</td><td class="am">{{ $n($summary['loan_fund']) }}</td></tr><tr><td>Social fund</td><td class="am">{{ $n($summary['social_fund']) }}</td></tr><tr class="tot"><td>TOTAL (TZS)</td><td class="am"><div>{{ $n($summary['loan_fund'] + $summary['social_fund']) }}</div></td></tr></table></td>
</tr></table>
<h3>Members</h3>
<table class="itm"><thead><tr><th>No.</th><th>Name</th><th class="r">Shares</th><th class="r">Social fund</th><th class="r">Principal</th><th class="r">Paid back</th><th class="r">Balance</th><th class="r">Late</th></tr></thead><tbody>
@forelse($memberRows as $row)<tr><td>{{ $row['member_no'] }}</td><td>{{ $row['name'] }}</td>@foreach(['shares', 'social', 'principal', 'repaid', 'open_balance', 'arrears'] as $key)<td class="r">{{ $n($row[$key]) }}</td>@endforeach</tr>@empty<tr><td colspan="8">No members yet.</td></tr>@endforelse
@if(count($memberRows))<tr class="sub"><td colspan="2">Total</td>@foreach(['shares', 'social', 'principal', 'repaid', 'open_balance', 'arrears'] as $key)<td class="r">{{ $n(collect($memberRows)->sum($key)) }}</td>@endforeach</tr>@endif
</tbody></table>
<h3>Open loans</h3>
<table class="itm"><thead><tr><th>Loan</th><th>Member</th><th>Paid out</th><th>Ends on</th><th class="r">Installment</th><th class="r">Paid</th><th class="r">Balance</th><th class="r">Late</th></tr></thead><tbody>
@forelse($group->openVicobaLoans as $loan)<tr><td>{{ $loan->loan_no }}</td><td>{{ $loan->client?->full_name ?? $loan->member?->client?->full_name ?? '—' }}</td><td>{{ $loan->disbursed_at?->format('d M Y') }}</td><td>{{ $loan->due_at?->format('d M Y') }}</td><td class="r">{{ $n($loan->weekly_installment) }}</td><td class="r">{{ $n($loan->repayments->sum('amount')) }}</td><td class="r">{{ $n($loan->balance) }}</td><td class="r">{{ $n($loan->arrears) }}</td></tr>@empty<tr><td colspan="8">No open loans.</td></tr>@endforelse
</tbody></table>
<p class="quiet">Loans run for {{ $config['cycle_weeks'] }} weeks with interest of {{ $config['interest_rate'] }}%.</p>
<x-pdf.signs :people="[['Prepared by', 'Name and signature'], ['Approved by', 'Name and signature'], ['Date', '']]" />
</x-pdf.page>
