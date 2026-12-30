@extends('layouts.app')
@section('title', 'Dividends - FedhaDesk')
@section('content')
@php $canSetup = auth()->user()->can('shares.setup'); @endphp
<x-page-head title="Dividends" subtitle="Profit shared out by shares, and the days they were held"><x-slot:actions>@if($canSetup && $products->isNotEmpty())<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newDividend')"><i class="ph ph-plus"></i> New dividend</button>@endif</x-slot:actions></x-page-head>

<x-stat-cards :cards="$cards" />
<section class="card"><x-list-tools :rows="$dividends" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Between</th><th>Shares of</th><th class="text-right">Members</th><th class="text-right">Dividend</th><th class="text-right">Paid</th><th>Status</th></tr></thead><tbody>
    @forelse($dividends as $dividend)<tr><td><a class="font-medium hover:underline" href="{{ route('savings.dividends.show', $dividend) }}">{{ $dividend->starts_on->format('d M Y') }} to {{ $dividend->ends_on->format('d M Y') }}</a></td><td>{{ $dividend->product->name }}</td><td class="text-right tabular-nums">{{ number_format($dividend->lines_count) }}</td><td class="text-right tabular-nums">{{ number_format($dividend->amount) }}</td><td class="text-right tabular-nums">{{ number_format($dividend->paid) }}</td><td><span class="badge badge-{{ ['Paid' => 'green', 'Approved' => 'blue'][$dividend->status] ?? 'gray' }}">{{ $dividend->status }}</span></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-hand-coins" title="No dividends" subtitle="At the end of the year, share part of the profit with the members." /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $dividends->links() }}</div>
@if($canSetup)<x-modal id="newDividend" icon="ph-hand-coins" title="New dividend" subtitle="Retained earnings in the books: TZS {{ number_format($kept) }}"><form method="POST" action="{{ route('savings.dividends.store') }}" class="space-y-4">@csrf
    @php $year = today()->subYear(); @endphp
    <x-field label="Shares of" name="share_product_id" required><select id="share_product_id" name="share_product_id" class="kade-input">@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="From" name="starts_on" required><x-form.input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $year->copy()->startOfYear()->toDateString()) }}" required /></x-field><x-field label="To" name="ends_on" required><x-form.input type="date" id="ends_on" name="ends_on" max="{{ today()->toDateString() }}" value="{{ old('ends_on', $year->copy()->endOfYear()->toDateString()) }}" required /></x-field>
        <x-field label="To share out (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="1" value="{{ old('amount') }}" required /></x-field><x-field label="Tax to keep back (%)" name="tax_pct" required><x-form.input type="number" id="tax_pct" name="tax_pct" min="0" max="50" step="any" value="{{ old('tax_pct', (float) $tax) }}" required /></x-field></div>
    @include('insurer._buttons', ['modal' => 'newDividend', 'label' => 'Work it out'])</form></x-modal>@endif
@endsection
