@extends('layouts.app')
@section('title', 'Who brings loans - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'loans'])
<x-page-head title="Who brings loans" subtitle="Agents, dealers and others, how their loans do, and what they earn"><x-slot:actions><a href="{{ route('loans.originators', ['export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> CSV</a>@can('originators.manage')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newOriginator')"><i class="ph ph-plus"></i> Add</button>@endcan </x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-money-wavy" label="Loans brought" :value="number_format($rows->sum('loans'))" :hint2="'By '.$rows->count().' '.Str::plural('partner', $rows->count())" />
    <x-stat-card icon="ph-hand-deposit" label="Lent" :value="'TZS '.number_format($rows->sum('lent'))" hint2="Paid out to borrowers" />
    <x-stat-card icon="ph-warning" label="Late over 30 days" :value="($rows->sum('outstanding') > 0 ? round($rows->sum(fn ($row) => $row['outstanding'] * $row['risk']) / $rows->sum('outstanding'), 1) : 0).'%'" hint2="Part of what is still owed" />
    <x-stat-card icon="ph-hand-coins" label="Commission owed" :value="'TZS '.number_format($rows->sum(fn ($row) => max(0, $row['owed'])))" hint2="Earned, not paid yet" />
</div>
<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th data-mark="ph-handshake">Name</th><th>Kind</th><th class="text-right">Leads</th><th class="text-right">Loans</th><th class="text-right">Lent</th><th class="text-right">Outstanding</th><th class="text-right">Over 30 days late</th><th class="text-right">Commission</th><th class="text-right">Owed</th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td><a class="font-medium hover:underline" href="{{ route('loans.originators.show', $row['one']) }}">{{ $row['one']->name }}</a> @unless($row['one']->is_active)<span class="badge badge-gray">Stopped</span>@endunless</td><td>{{ \App\Models\Originator::KINDS[$row['one']->kind] }}</td><td class="text-right tabular-nums">{{ $row['one']->leads_count }}</td><td class="text-right tabular-nums">{{ $row['loans'] }}</td><td class="text-right tabular-nums">{{ number_format($row['lent']) }}</td><td class="text-right tabular-nums">{{ number_format($row['outstanding']) }}</td><td class="text-right tabular-nums {{ $row['risk'] > 10 ? 'text-red-700 font-medium' : '' }}">{{ $row['risk'] }}%</td><td class="text-right tabular-nums">{{ $row['one']->commission_pct }}%</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['owed']) }}</td></tr>
    @empty<tr><td colspan="9"><x-empty icon="ph-megaphone-simple" title="Nobody on the list" subtitle="Add agents and dealers, then choose them on the application." /></td></tr>@endforelse
</tbody></table></div></section>
@can('originators.manage')<x-modal id="newOriginator" icon="ph-megaphone-simple" title="Who brings loans"><form method="POST" action="{{ route('loans.originators.store') }}" class="space-y-4">@csrf @include('loans._originator_fields', ['originator' => null]) @include('insurer._buttons', ['modal' => 'newOriginator', 'label' => 'Save'])</form></x-modal>@endcan
@endsection
