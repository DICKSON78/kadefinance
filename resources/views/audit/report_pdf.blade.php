@php $n = fn ($amount) => number_format((float) $amount); $asked = $checks->where('count', '>', 0); $open = $findings->where('status', '!=', 'Closed'); @endphp
<x-pdf.page title="Audit report" :number="$period->label()" :institution="$institution" :meta="['Prepared by' => $by->name, 'As' => $by->account_type, 'On' => now()->format('d M Y H:i')]">
<table class="kpi"><tr>
    <td><span>To look into</span><b>{{ $n($asked->sum('count')) }}</b><p>{{ $asked->count() }} of {{ $checks->count() }} checks</p></td>
    <td><span>Serious</span><b>{{ $n($asked->where('risk', 'High')->sum('count')) }}</b><p>{{ $asked->where('risk', 'High')->count() }} checks of high risk</p></td>
    <td><span>Open findings</span><b>{{ $open->count() }}</b><p>TZS {{ $n($open->sum('amount')) }}</p></td>
    <td><span>Sealed records</span><b>{{ $look ? ($look['whole'] ? 'Untouched' : 'Changed') : 'Not checked' }}</b><p>{{ $look ? \Carbon\Carbon::parse($look['at'])->format('d M Y H:i') : '' }}</p></td>
</tr></table>
<h3>Money accounts</h3>
<table class="itm"><thead><tr><th>Account</th><th class="r">At the start</th><th class="r">Came in</th><th class="r">Went out</th><th class="r">At the end</th></tr></thead><tbody>
@foreach($places as $row)<tr><td>{{ $row['coa']->name }}</td><td class="r">{{ $n($row['opening']) }}</td><td class="r">{{ $n($row['in']) }}</td><td class="r">{{ $n($row['out']) }}</td><td class="r">{{ $n($row['closing']) }}</td></tr>@endforeach
<tr class="sub"><td>Total</td><td class="r">{{ $n($places->sum('opening')) }}</td><td class="r">{{ $n($places->sum('in')) }}</td><td class="r">{{ $n($places->sum('out')) }}</td><td class="r">{{ $n($places->sum('closing')) }}</td></tr></tbody></table>
@if($proof)
<h3>The books against the records</h3>
<table class="itm"><thead><tr><th>What</th><th class="r">In the books</th><th class="r">On the records</th><th class="r">Difference</th></tr></thead><tbody>
@foreach($proof as $row)<tr><td>{{ $row['what'] }}</td><td class="r">{{ $n($row['books']) }}</td><td class="r">{{ $n($row['records']) }}</td><td class="r">{{ $n($row['difference']) }}</td></tr>@endforeach</tbody></table>
@endif
<h3>Checks on every record</h3>
<table class="itm tight"><thead><tr><th>Check</th><th>Risk</th><th class="r">Found</th><th class="r">Amount (TZS)</th></tr></thead><tbody>
@foreach($checks as $row)<tr><td><b>{{ $row['title'] }}</b><br>{{ $row['why'] }}</td><td>{{ $row['risk'] }}</td><td class="r">{{ $row['count'] ? $n($row['count']) : 'None' }}</td><td class="r">{{ $row['amount'] > 0 ? $n($row['amount']) : '' }}</td></tr>@endforeach</tbody></table>
<h3>Findings</h3>
@forelse($findings as $finding)
<table class="itm" style="margin-bottom:3mm"><tbody>
<tr class="sub"><td colspan="2">{{ $finding->finding_no }}. {{ $finding->title }} ({{ $finding->risk }} risk, {{ strtolower($finding->status) }})</td></tr>
<tr><th style="width:24%">What was seen</th><td>{!! nl2br(e($finding->detail)) !!}</td></tr>
@if($finding->amount)<tr><th>Amount (TZS)</th><td>{{ $n($finding->amount) }}</td></tr>@endif
@if($finding->advice)<tr><th>To be done</th><td>{{ $finding->advice }}</td></tr>@endif
<tr><th>Answer</th><td>{!! $finding->answer ? nl2br(e($finding->answer)).'<br>'.e($finding->answerer?->name.', '.$finding->answered_at->format('d M Y')) : 'Not answered'.($finding->answer_by ? ', due '.$finding->answer_by->format('d M Y') : '') !!}</td></tr>
@if($finding->status === 'Closed')<tr><th>Closed</th><td>{{ $finding->closing_note }}. {{ $finding->closer?->name }}, {{ $finding->closed_at->format('d M Y') }}</td></tr>@endif
</tbody></table>
@empty<p class="txt">No findings were written.</p>@endforelse
@if($look)
<h3>Codes of the last seals</h3>
<table class="itm tight"><tbody>@foreach($look['kinds'] as $row)<tr><th style="width:24%">{{ $row['name'] }}</th><td>{{ $row['code'] ?? 'Not sealed yet' }}<br>{{ $n($row['records']) }} records, {{ $row['whole'] ? 'as they were written' : 'changed: '.$row['broken'] }}</td></tr>@endforeach</tbody></table>
<p class="quiet">Keep this page. Typed in under Audit, Proof of Records, a code shows whether anything before it was changed later.</p>
@endif
<table class="signs"><tr><td><div class="line">Auditor</div><p>Name, signature and date</p></td><td><div class="line">Management</div><p>Name, signature and date</p></td><td><div class="line">Board</div><p>Name, signature and date</p></td></tr></table>
</x-pdf.page>
