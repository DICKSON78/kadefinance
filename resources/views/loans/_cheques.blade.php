@php $tones = ['Held' => 'gray', 'Banked' => 'blue', 'Cleared' => 'green', 'Bounced' => 'red', 'Returned' => 'gray']; $steps = ['Held' => ['Banked', 'Returned'], 'Banked' => ['Cleared', 'Bounced'], 'Bounced' => ['Banked', 'Returned']]; @endphp
<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Dated</th><th>Cheque</th>@if($withLoan)<th>Borrower</th><th>Loan</th>@endif<th class="text-right">Amount</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($cheques as $cheque)
        <tr><td>{{ $cheque->dated->format('d M Y') }}</td><td><span class="font-medium">{{ $cheque->cheque_no }}</span><span class="block text-xs text-gray-600">{{ $cheque->bank }}</span></td>
            @if($withLoan)<td><x-person :of="$cheque->loan?->client" /></td><td><a href="{{ route('loans.show', $cheque->loan_id) }}#payments" class="text-[#4E5186] hover:underline">{{ $cheque->loan?->loan_no }}</a></td>@endif
            <td class="text-right tabular-nums font-semibold">{{ number_format($cheque->amount) }}</td><td><span class="badge badge-{{ $tones[$cheque->status] }}" title="{{ $cheque->note }}">{{ $cheque->status }}</span></td>
            <td class="text-right">@can('loans.repay')@foreach($steps[$cheque->status] ?? [] as $step)
                @continue($step === 'Banked' && $cheque->dated->isFuture())
                <form method="POST" action="{{ route('loans.cheques.update', $cheque) }}" class="inline" data-confirm="Record cheque {{ $cheque->cheque_no }} as {{ strtolower($step) }}?">@csrf<input type="hidden" name="status" value="{{ $step }}"><input type="hidden" name="on" value="{{ today()->toDateString() }}"><button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">{{ $step }}</button></form>
            @endforeach @endcan</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-article" title="No cheques here" /></td></tr>@endforelse</tbody>
</table></div>
