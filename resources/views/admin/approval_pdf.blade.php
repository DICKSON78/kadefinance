<x-pdf.page title="Approval" :number="'No. '.$held->id" :badge="$held->status" :institution="$institution" :meta="['Asked on' => $held->created_at->format('d M Y'), 'Agreed on' => $held->decided_at?->format('d M Y')]">
<table class="itm"><tbody>
<tr><th style="width:34%">What was done</th><td>{{ $held->label() }}</td></tr>
@if($held->subject)<tr><th>About</th><td>{{ $held->subject }}</td></tr>@endif
@if($held->amount !== null)<tr><th>Amount (TZS)</th><td>{{ number_format($held->amount, 2) }}</td></tr>@endif
{{-- The subject and the amount stand above already. --}}
@foreach($held->details() as $name => $value)@continue($value === $held->subject || ($held->amount !== null && is_numeric($value) && (float) $value === $held->amount))<tr><th>{{ $name }}</th><td>{{ $value }}</td></tr>@endforeach
</tbody></table>
<x-pdf.signed :signing="$signing" />
</x-pdf.page>
