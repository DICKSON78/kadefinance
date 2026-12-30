@extends('layouts.app')

@section('title', 'Income and costs - FedhaDesk')

@section('content')
@php use App\Services\VicobaMoney; use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Income and costs" subtitle="Money that does not come from members at a meeting: grants, a group business, stationery, a loan from a lender"><x-slot:actions>@include('vicoba._picker')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('out')"><i class="ph ph-arrow-up"></i> Money out</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('in')"><i class="ph ph-arrow-down"></i> Money in</button></x-slot:actions></x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4"><x-stat-card icon="ph-arrow-down" label="Came in" :value="Money::short($in)" hint2="Not from meetings" /><x-stat-card icon="ph-arrow-up" label="Went out" :value="Money::short($out)" hint2="Not loans to members" /><x-stat-card icon="ph-equals" label="Left over" :value="Money::short($in - $out)" hint2="In, less out" /><x-stat-card icon="ph-bank" label="Owed to lenders" :value="Money::short($borrowed)" hint2="Paid back before a share-out" /></div>
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-4 items-start">
    <section class="card"><x-list-tools :rows="$entries" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th>@unless($chosen)<th>Group</th>@endunless<th>What</th><th>Note</th><th class="text-right">In</th><th class="text-right">Out</th></tr></thead><tbody>
        @forelse($entries as $row)<tr><td>{{ $row->happened_on->format('d M Y') }}</td>@unless($chosen)<td>{{ $row->group->name }}</td>@endunless<td>{{ $row->category ?? 'Correction' }}<span class="block text-xs text-gray-500">{{ $row->fund === 'social_fund' ? 'Social fund' : 'Loan fund' }}</span></td><td class="text-gray-600">{{ $row->note }}</td><td class="text-right tabular-nums">{{ $row->direction === 'in' ? number_format($row->amount) : '' }}</td><td class="text-right tabular-nums">{{ $row->direction === 'out' ? number_format($row->amount) : '' }}</td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-arrows-down-up" title="Nothing yet" /></td></tr>@endforelse</tbody></table></div>@if($entries->hasPages())<div class="px-5 py-4">{{ $entries->links() }}</div>@endif</section>
    <section class="card p-5"><h2 class="font-semibold mb-3">Where the costs went</h2><x-share-bars :rows="$costs" empty="No costs yet." /></section>
</div>
@foreach(['in' => ['Money in', 'ph-arrow-down', VicobaMoney::MONEY_IN], 'out' => ['Money out', 'ph-arrow-up', VicobaMoney::MONEY_OUT]] as $direction => [$title, $icon, $kinds])
<x-modal :id="$direction" :icon="$icon" :title="$title"><form method="POST" action="{{ route('vicoba.money.store') }}" class="space-y-4">@csrf<input type="hidden" name="direction" value="{{ $direction }}">@include('vicoba._groups')
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="What it is" name="category" required><x-form.select name="category" required>@foreach($kinds as $kind)<option @selected(old('category') === $kind)>{{ $kind }}</option>@endforeach</x-form.select></x-field><x-field label="Fund" name="fund" required><x-form.select name="fund" required><option value="loan_fund">Loan fund</option><option value="social_fund" @selected(old('fund') === 'social_fund')>Social fund</option></x-form.select></x-field>
    <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" min="1" name="amount" :value="old('amount')" required /></x-field><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field></div>
    <x-field label="Note" name="note" required><x-form.input name="note" :value="old('note')" required maxlength="200" /></x-field>@include('vicoba._foot', ['id' => $direction, 'label' => 'Save'])</form></x-modal>
@endforeach
@endif
@endsection
