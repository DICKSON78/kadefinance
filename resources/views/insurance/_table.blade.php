<div class="overflow-x-auto [&_td]:whitespace-nowrap">
    <table class="kade-table kade-table-dense">
        <thead>
            <tr><th>Loan</th><th>Borrower</th><th>Product</th><th class="text-right">Paid out</th><th class="text-right">Insurance fee</th><th>Date</th><th>Status</th></tr>
        </thead>
        <tbody>
            @forelse($loans as $loan)
                <tr>
                    <td><a href="{{ route('loans.show', $loan) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $loan->loan_no }}</a></td>
                    <td><x-person :of="$loan->client" /></td>
                    <td>{{ $loan->product?->name }}</td>
                    <td class="text-right tabular-nums">{{ number_format($loan->disbursed_amount) }}</td>
                    <td class="text-right tabular-nums">{{ $loan->insurance_fee > 0 ? number_format($loan->insurance_fee) : '—' }}</td>
                    <td class="text-gray-500">{{ $loan->disbursement_date?->format('d M Y') }}</td>
                    <td><span class="badge badge-{{ ['Disbursed' => 'brand', 'Active' => 'green', 'Paid' => 'green', 'Bad' => 'red'][$loan->status] ?? 'gray' }}">{{ str_replace('_', ' ', $loan->status) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center py-8 text-gray-500">No loans here.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
