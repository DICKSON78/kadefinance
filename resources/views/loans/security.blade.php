@extends('layouts.app')
@section('title', $security->name.' - FedhaDesk')
@section('content')
<x-page-head :title="$security->name" :subtitle="$security->code.', '.\App\Models\Security::KINDS[$security->kind]" back="Shares and bonds" :backUrl="route('loans.securities')">@can('securities.manage')<x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('editSecurity')"><i class="ph ph-pencil-simple"></i> Edit</button></x-slot:actions> @endcan</x-page-head>
<div class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">
    <section class="card lg:col-span-2"><div class="card-header"><h2 class="font-semibold">Put up for loans</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Loan</th><th>Borrower</th><th class="text-right">Units</th><th class="text-right">Worth</th><th></th></tr></thead><tbody>
        @forelse($items as $item)<tr><td><a class="font-medium hover:underline" href="{{ route('loans.show', $item->loan_id) }}#security">{{ $item->loan?->loan_no }}</a></td><td><x-person :of="$item->loan?->client" /></td><td class="text-right tabular-nums">{{ number_format($item->quantity) }}</td><td class="text-right tabular-nums">{{ number_format($item->value) }}</td><td><span class="badge badge-{{ $item->status === 'Active' ? 'green' : 'gray' }}">{{ $item->status === 'Active' ? 'Held' : $item->status }}</span></td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-shield-check" title="Not put up yet" subtitle="It is added on the page of a loan." /></td></tr>@endforelse
    </tbody></table></div></section>
    <section class="card"><div class="card-header"><h2 class="font-semibold">Prices</h2></div><x-list-tools :rows="$prices" /><table class="kade-table"><tbody>@foreach($prices as $price)<tr><td>{{ $price->priced_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($price->price, 2) }}</td></tr>@endforeach</tbody></table><div class="px-4 py-2">{{ $prices->links() }}</div></section>
</div>
@can('securities.manage')<x-modal id="editSecurity" icon="ph-pencil-simple" title="{{ $security->name }}" size="lg"><form method="POST" action="{{ route('loans.securities.update', $security) }}" class="space-y-4">@csrf @method('PUT') @include('loans._security_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($security->is_active)> Still taken</label>@include('insurer._buttons', ['modal' => 'editSecurity', 'label' => 'Save'])</form></x-modal>@endcan
@endsection
