<div class="overflow-x-auto [&_td]:whitespace-nowrap">
    <table class="kade-table">
        <thead><tr><th>Date</th><th>What</th><th>Reference</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th></tr></thead>
        <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td>{{ $transaction->created_at?->format('d M Y') }}</td>
                    <td class="!whitespace-normal min-w-48"><span class="font-medium">{{ $transaction->name() }}</span><span class="block text-xs text-gray-600">{{ $transaction->description }}</span></td>
                    <td>{{ $transaction->reference }}@if($transaction->payer_reference)<span class="block text-xs text-gray-600">{{ $transaction->payer_reference }}</span>@endif
                        @if(in_array($transaction->type, ['Deposit', 'Withdrawal']))<button type="button" class="block text-xs text-[#4E5186] hover:underline no-print" data-look="pdf" data-look-url="{{ route('savings.receipt', $transaction) }}" data-look-name="Receipt {{ $transaction->reference }}">Receipt</button>@endif
                        @if($transaction->reversed_at)<span class="badge badge-gray" title="{{ $transaction->reversal_reason }}">Reversed</span>
                        @elseif(in_array($transaction->type, ['Deposit', 'Withdrawal']) && $account->status === 'Active' && auth()->user()->can('savings.reverse'))
                            <button type="button" class="js-reverse block text-xs text-red-700 hover:underline no-print" data-url="{{ route('savings.reverse', $transaction) }}" data-what="{{ $transaction->reference }}, TZS {{ number_format($transaction->amount) }}">Reverse</button>
                        @endif
                    </td>
                    <td class="text-right tabular-nums font-semibold text-green-700">{{ $transaction->isCredit() ? number_format($transaction->amount) : '' }}</td>
                    <td class="text-right tabular-nums font-semibold text-red-700">{{ $transaction->isCredit() ? '' : number_format($transaction->amount) }}</td>
                    <td class="text-right tabular-nums">{{ number_format($transaction->balance_after) }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty icon="ph-receipt" title="No transactions" subtitle="Deposits and withdrawals show here." /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
