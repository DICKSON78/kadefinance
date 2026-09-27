{{-- Shared loan list table: expects $loans (paginator).
     Optional: $cols (array of titles), $title, $subtitle, $count --}}
<x-data-card :title="$title ?? 'Loans'" :subtitle="$subtitle ?? null" :count="$count ?? null">
    <x-slot:actions>
        {{ $actions ?? '' }}
    </x-slot:actions>

    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th>Product</th>
                <th class="text-right">Amount</th>
                <th>Tenor</th>
                <th>Status</th>
                <th>Date</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($loans as $loan)
            <tr>
                <td class="font-semibold" style="color:#800020;">{{ $loan->loan_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$loan->client?->full_name ?? '—'" tone="brand" />
                        <div>
                            <strong>{{ $loan->client?->full_name ?? '—' }}</strong>
                            <small>{{ $loan->client?->client_no ?? '' }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $loan->product?->name ?? '—' }}</td>
                <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                <td>{{ $loan->tenor }} {{ $loan->tenor_unit ?? 'months' }}</td>
                <td>
                    @php $map = ['Pending'=>'amber','Approved_Level1'=>'blue','Approved'=>'blue','Disbursed'=>'brand','Active'=>'green','Rejected'=>'red','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray']; @endphp
                    <span class="badge badge-{{ $map[$loan->status] ?? 'gray' }}">{{ str_replace('_',' ',$loan->status) }}</span>
                </td>
                <td class="text-gray-500 text-sm">{{ ($loan->application_date ?? $loan->disbursement_date)?->format('d M Y') }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('loans.show', $loan) }}"
                           class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8">
                    <x-empty icon="fa-file-invoice-dollar" title="No loans yet" subtitle="Loans will appear here once added." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <x-slot:footer>
        <div class="px-6 py-4">{{ $loans->links() }}</div>
    </x-slot:footer>
</x-data-card>