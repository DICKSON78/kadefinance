@extends('layouts.app')

@section('title', 'Signed agreements - FedhaDesk')

@section('content')
<x-page-head title="Signed agreements" subtitle="Agreements that went out to be signed, and which came back" />
<x-stat-cards :cards="$cards" />

<div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print">
    @foreach(['out' => 'Not returned yet', 'back' => 'Returned'] as $key => $label)<a href="{{ route('loans.agreements', ['show' => $key]) }}" class="kade-chip shrink-0 {{ $show === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach
</div>

<x-data-card :rows="$loans" :title="$show === 'back' ? 'Returned' : 'Not returned yet'" :count="$loans->total()">
    <table class="kade-table">
        <thead><tr><th>Loan</th><th>Borrower</th><th class="text-right">Amount</th><th>Approved</th><th>Paid out</th><th>Officer</th><th>Agreement</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
            @forelse($loans as $loan)
                @php $signed = $loan->documents->first(); @endphp
                <tr>
                    <td><a href="{{ route('loans.show', $loan) }}#documents" class="font-medium text-[#4E5186] hover:underline whitespace-nowrap">{{ $loan->loan_no }}</a></td>
                    <td><div class="cell-client"><x-avatar :of="$loan->client" /><div><strong>{{ $loan->client?->full_name }}</strong><small>{{ $loan->client?->phone }}</small></div></div></td>
                    <td class="text-right tabular-nums whitespace-nowrap">TZS {{ number_format((float) ($loan->disbursed_amount ?: $loan->approved_amount)) }}</td>
                    <td class="whitespace-nowrap">{{ $loan->approval_date?->format('d M Y') ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $loan->disbursement_date?->format('d M Y') ?? 'Not yet' }}</td>
                    <td>{{ $loan->loanOfficer?->name ?? '—' }}</td>
                    <td><span class="badge badge-{{ ! $signed ? 'amber' : ($signed->verdict === 'Accepted' ? 'green' : 'blue') }} whitespace-nowrap">{{ ! $signed ? 'Not returned' : ($signed->verdict === 'Accepted' ? 'Checked' : 'To be checked') }}</span></td>
                    <td><div class="flex justify-end gap-1.5">
                        @if($signed)<button type="button" class="kade-icon-btn kade-icon-btn-blue" title="Look at the signed one" aria-label="Look at the signed agreement" data-look="{{ $signed->look() }}" data-look-url="{{ route('documents.show', $signed) }}" data-look-name="{{ $loan->loan_no }}, signed"><i class="ph ph-seal-check"></i></button>@endif
                        <button type="button" class="kade-icon-btn" title="Agreement to print" aria-label="Agreement to print" data-look="pdf" data-look-url="{{ route('loans.agreement', $loan) }}" data-look-name="Agreement {{ $loan->loan_no }}"><i class="ph ph-eye"></i></button>
                        <a href="{{ route('loans.show', $loan) }}#documents" class="kade-icon-btn" title="Add the signed one" aria-label="Open the papers of this loan"><i class="ph ph-upload-simple"></i></a>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="ph-seal-check" :title="$show === 'back' ? 'None returned yet' : 'Every agreement is back'" subtitle="Add a signed agreement on the page of its loan, under Papers." /></td></tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer><div class="px-6 py-4">{{ $loans->links() }}</div></x-slot:footer>
</x-data-card>
@endsection
