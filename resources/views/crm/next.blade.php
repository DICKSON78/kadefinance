@extends('layouts.app')
@section('title', 'Next loans - FedhaDesk')
@section('content')
@php use App\Support\Money; $may = auth()->user()->can('loans.apply'); @endphp
<x-page-head title="Next Loans" subtitle="Borrowers who paid well and may want another one"><x-slot:actions>@can('crm.manage')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('careRules')"><i class="ph ph-sliders-horizontal"></i> Rules</button>@endcan</x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users" label="To talk to" :value="number_format($total)" hint2="They paid well" />
    <x-stat-card icon="ph-money-wavy" label="You can offer" :value="Money::short($amount)" hint2="If all of them say yes" />
    <x-stat-card icon="ph-check-circle" label="Loan is over" :value="number_format($free)" :hint2="($total - $free).' at the end of one'" />
    <x-stat-card icon="ph-megaphone" label="Agreed to offers" :value="number_format($agreed)" hint2="Call or visit the others" />
</div>
<section class="card"><x-list-tools :rows="$rows" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>Last loan</th><th class="text-right">Repaid</th><th>Paid on time</th><th class="text-right">Offer</th><th></th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td><x-person :of="$row['client']" :sub="$row['client']->phone" /></td><td><a href="{{ route('loans.show', $row['loan']) }}" class="hover:underline">{{ $row['loan']->loan_no }}</a><span class="block text-xs text-gray-600">TZS {{ number_format((float) $row['loan']->disbursed_amount) }}, {{ $row['loan']->product?->name }}</span></td>
        <td class="text-right tabular-nums">{{ $row['part'] }}%</td><td class="whitespace-nowrap">{{ $row['onTime'] }} of {{ $row['due'] }}</td><td class="text-right"><b class="tabular-nums font-semibold">{{ number_format($row['offer']) }}</b><span class="block text-xs text-gray-600">{{ $row['why'] }}</span></td>
        <td class="text-right whitespace-nowrap"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="talkTo(@js(['id' => $row['client']->id, 'name' => $row['client']->full_name, 'offer' => number_format($row['offer'])]))">Call</button>@if($may) <a href="{{ route('loans.create', ['client_id' => $row['client']->id]) }}" class="kade-btn kade-btn-primary kade-btn-xs">Apply</a>@endif</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-trend-up" title="Nobody now" subtitle="Borrowers show here once three quarters of a loan is repaid well." /></td></tr>@endforelse
</tbody></table></div>@if($rows->hasPages())<div class="p-4">{{ $rows->links() }}</div>@endif</section>
<x-modal id="talk" icon="ph-phone" title="Call about the next loan" subtitle="&nbsp;"><form method="POST" action="{{ route('crm.tasks.store') }}" class="space-y-4">@csrf<input type="hidden" name="client_id"><input type="hidden" name="kind" value="Call">
    <x-field label="What to do" name="talk_title" required><x-form.input id="talk_title" name="title" maxlength="255" required /></x-field><div class="grid sm:grid-cols-2 gap-4"><x-field label="Who" name="talk_who"><x-form.select id="talk_who" name="assigned_to">@foreach($officers as $one)<option value="{{ $one->id }}" @selected(auth()->id() === $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field><x-field label="Day" name="talk_day" required><x-form.input type="date" id="talk_day" name="due_on" min="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field></div>
    @include('insurer._buttons', ['modal' => 'talk', 'label' => 'Put it on the list'])</form></x-modal>
@include('crm._care_rules')
<script>function talkTo(one) { const form = document.querySelector('#talk form'); form.client_id.value = one.id; form.title.value = 'Offer ' + one.name + ' a next loan of TZS ' + one.offer; openModal('talk'); }</script>
@endsection
