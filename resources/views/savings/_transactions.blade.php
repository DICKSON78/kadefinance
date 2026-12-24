<div class="overflow-x-auto [&_td]:whitespace-nowrap">
    <table class="kade-table">
        <thead><tr><th>Date</th><th>What</th><th>Reference</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th></tr></thead>
        <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td>{{ $transaction->created_at?->format('d M Y') }}</td>
                    <td class="!whitespace-normal min-w-48"><span class="font-medium">{{ str_replace('_', ' ', $transaction->type) }}</span><span class="block text-xs text-gray-600">{{ $transaction->description }}</span></td>
                    <td>{{ $transaction->reference }}</td>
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
