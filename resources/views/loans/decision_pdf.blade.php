<x-pdf.page title="Record of a decision" :number="$loan->loan_no" :badge="$decision->outcome" :institution="$loan->institution" :meta="['Decided on' => $decision->decided_at->format('d M Y, H:i'), 'By' => $decision->decided_by_name, 'As' => $decision->decided_as]">
<table class="kpi"><tr><td><span>Amount</span><b>TZS {{ number_format($decision->amount) }}</b></td><td><span>Borrower</span><b>{{ $loan->client?->full_name }}</b></td><td><span>Score</span><b>{{ $facts['score']['score'] ?? 'None' }}</b><p>{{ $facts['score']['rating'] ?? '' }}</p></td></tr></table>
@if(! $decision->isUntouched())<div class="note"><b>This record was changed after the decision. Do not rely on it.</b></div>@endif
@if($decision->note)<div class="note"><b>{{ $decision->outcome === 'Approved' ? 'Note' : 'Reason' }}:</b> {{ $decision->note }}</div>@endif
@if($facts['warnings'])<h3>{{ $decision->outcome === 'Approved' ? 'Approved in spite of' : 'What stood in the way' }}</h3><ul class="txt">@foreach($facts['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>@endif
@foreach($facts['groups'] as $title => $rows)
<h3>{{ $title }}</h3><table class="itm"><tbody>@foreach($rows as [$label, $value])<tr><th style="width:36%">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach</tbody></table>
@endforeach
@if($facts['score'])<h3>How the score was made</h3><table class="itm"><thead><tr><th>Part</th><th>Points</th><th>Why</th></tr></thead><tbody>@foreach($facts['score']['parts'] as $part)<tr><td>{{ $part['label'] }}</td><td style="white-space:nowrap">{{ $part['points'] }}</td><td>{{ $part['detail'] }}</td></tr>@endforeach</tbody></table><p class="quiet">{{ implode(' ', [...$facts['score']['flags'], 'Advice: '.$facts['score']['advice']]) }}</p>@endif
@if($facts['rules'])<h3>Own rules on that day</h3><table class="itm"><thead><tr><th>Rule</th><th>Asks whether</th><th>Found</th><th>What followed</th></tr></thead><tbody>@foreach($facts['rules'] as $rule)<tr><td>{{ $rule['name'] }}</td><td>{{ $rule['asks'] }}</td><td>{{ $rule['found'] }}</td><td>{{ $rule['result'] }}</td></tr>@endforeach</tbody></table>@endif
</x-pdf.page>
