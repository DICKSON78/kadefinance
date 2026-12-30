@extends('layouts.app')

@section('title', 'Fines - FedhaDesk')

@section('content')
@php use App\Support\Money; $types = $chosen ? collect([['name' => 'Absent from the meeting', 'amount' => $chosen->config['fine_amount']], ['name' => 'Late for the meeting', 'amount' => $chosen->config['late_fine']], ...$chosen->config['other_fines']])->where('amount', '>', 0)->values() : collect(); @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Fines" subtitle="Fines for being absent or late are given while recording a meeting"><x-slot:actions>@include('vicoba._picker')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('fine')"><i class="ph ph-gavel"></i> Give a fine</button></x-slot:actions></x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-gavel" label="Not paid" :value="Money::short($owed)" :hint2="$open.' fines'" /><x-stat-card icon="ph-check-circle" label="Paid so far" :value="Money::short($paid)" hint2="By members" /><x-stat-card icon="ph-hand-heart" label="Let go" :value="Money::short($waived)" hint2="Forgiven by the group" />
    <x-stat-card icon="ph-arrow-right" label="Money goes to" :value="$chosen ? ($chosen->config['fines_to'] === 'loan_fund' ? 'Loan fund' : 'Social fund') : 'By group'" hint2="From the group rules" />
</div>
<section class="card"><div class="card-header"><div class="kade-tabs">@foreach(['' => 'Not paid', 'all' => 'All'] as $key => $label)<a href="{{ route('vicoba.fines', array_filter(['group' => request('group'), 'show' => $key])) }}" class="kade-tab {{ (string) request('show') === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div></div>
<x-list-tools :rows="$fines" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th><th>Member</th><th>Why</th><th class="text-right">Fine</th><th class="text-right">Owes</th><th></th></tr></thead><tbody>
    @forelse($fines as $fine)<tr><td>{{ $fine->fined_on->format('d M Y') }}</td><td class="font-medium">{{ $fine->member->name }}@unless($chosen)<span class="block text-xs font-normal text-gray-500">{{ $fine->group->name }}</span>@endunless</td><td>{{ $fine->reason }}@if($fine->note)<span class="block text-xs text-gray-500">{{ $fine->note }}</span>@endif</td><td class="text-right tabular-nums">{{ number_format($fine->amount) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($fine->owed()) }}</td>
        <td class="text-right">@if($fine->status === 'Open')<div class="flex justify-end gap-2"><button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="openModal('pay{{ $fine->id }}')">Receive</button><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('waive{{ $fine->id }}')">Let go</button></div>@else<span class="badge badge-{{ $fine->status === 'Paid' ? 'green' : 'gray' }}">{{ $fine->status === 'Paid' ? 'Paid' : 'Let go' }}</span>@endif</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-gavel" title="No fines here" /></td></tr>@endforelse</tbody></table></div>@if($fines->hasPages())<div class="px-5 py-4">{{ $fines->links() }}</div>@endif</section>
@foreach($fines->where('status', 'Open') as $fine)
<x-modal :id="'pay'.$fine->id" icon="ph-money" title="Receive a fine" :subtitle="$fine->member->name.', '.$fine->reason"><form method="POST" action="{{ route('vicoba.fines.pay', $fine) }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" min="1" name="amount" :value="$fine->owed()" max="{{ $fine->owed() }}" step="0.01" required /></x-field><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="today()->toDateString()" max="{{ today()->toDateString() }}" required /></x-field></div>@include('vicoba._foot', ['id' => 'pay'.$fine->id, 'label' => 'Receive'])</form></x-modal>
<x-modal :id="'waive'.$fine->id" icon="ph-hand-heart" title="Let the fine go" :subtitle="$fine->member->name.', TZS '.number_format($fine->owed())"><form method="POST" action="{{ route('vicoba.fines.waive', $fine) }}" class="space-y-4">@csrf<x-field label="Why" name="reason" required><x-form.input name="reason" required minlength="3" maxlength="160" /></x-field>@include('vicoba._foot', ['id' => 'waive'.$fine->id, 'label' => 'Let it go'])</form></x-modal>
@endforeach
<x-modal id="fine" icon="ph-gavel" title="Give a fine"><form method="POST" action="{{ route('vicoba.fines.store') }}" class="space-y-4" x-data="{ types: @js($types), reason: @js(old('reason', '')), amount: @js(old('amount', '')) }">@csrf
    <x-field label="Member" name="member_id" required><x-form.select name="member_id" required>@include('vicoba._people')</x-form.select></x-field>
    <div class="flex flex-wrap gap-2" x-show="types.length"><template x-for="type in types" :key="type.name"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="reason = type.name; amount = type.amount" x-text="type.name"></button></template></div>
    <x-field label="Why" name="reason" required><input class="kade-input" name="reason" x-model="reason" required maxlength="120"></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="amount" required><input class="kade-input" type="number" min="1" name="amount" x-model="amount" required></x-field><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field></div>
    @include('vicoba._foot', ['id' => 'fine', 'label' => 'Give the fine'])</form></x-modal>
@endif
@endsection
