<div class="overflow-x-auto [&_td]:whitespace-nowrap">
    <table class="kade-table">
        <thead><tr><th>Date</th><th>Account</th><th>What for</th><th class="text-right">In</th><th class="text-right">Out</th></tr></thead>
        <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td>{{ $transaction->transaction_date?->format('d M Y') }}</td>
                    <td class="font-medium">{{ $transaction->account?->name ?? 'Closed account' }}</td>
                    <td class="!whitespace-normal min-w-52">{{ str_replace('_', ' ', $transaction->description) }}</td>
                    <td class="text-right tabular-nums font-semibold text-green-700">{{ $transaction->type === 'Deposit' ? number_format($transaction->amount) : '' }}</td>
                    <td class="text-right tabular-nums font-semibold text-red-700">{{ $transaction->type === 'Deposit' ? '' : number_format($transaction->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty icon="ph-clock-counter-clockwise" title="No movements" subtitle="Money put in or taken out shows here." /></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
