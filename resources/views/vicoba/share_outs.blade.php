@extends('layouts.app')

@section('title', 'Share-out - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Share-out" subtitle="At the end of a cycle the loan fund is divided by the shares"><x-slot:actions>@include('vicoba._picker')</x-slot:actions></x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<x-stat-cards :cards="$cards" />
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Cycles running</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Group</th><th>Cycle</th><th>Should end</th><th class="text-right">Shares</th><th class="text-right">Cash to share</th><th class="text-right">Members owe</th><th></th></tr></thead><tbody>
    @forelse($running as $row)<tr><td class="font-medium">{{ $row['group']->name }}</td><td>{{ $row['group']->cycle_number }}</td><td>{{ $row['ends']->format('d M Y') }} @if($row['ends']->isPast())<span class="badge badge-amber">Time is up</span>@endif</td><td class="text-right tabular-nums">{{ number_format($row['plan']['shares']) }}</td><td class="text-right tabular-nums">{{ number_format($row['plan']['fund']) }}</td><td class="text-right tabular-nums">{{ number_format($row['plan']['debts']) }}</td><td class="text-right"><a href="{{ route('vicoba.shareout', $row['group']) }}" class="kade-btn kade-btn-outline kade-btn-xs">See each member</a></td></tr>
    @empty<tr><td colspan="7" class="text-center py-8 text-gray-500">No cycle is running.</td></tr>@endforelse
    @foreach($ended as $group)<tr><td class="font-medium">{{ $group->name }}</td><td>{{ $group->cycle_number }}</td><td colspan="4">Shared out{{ $group->last_share_out_at ? ' on '.$group->last_share_out_at->format('d M Y') : '' }}</td><td class="text-right"><form method="POST" action="{{ route('vicoba.cycle.start', $group) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Start cycle {{ $group->cycle_number + 1 }}</button></form></td></tr>@endforeach
</tbody></table></div></section>
<section class="card"><div class="card-header"><h2 class="font-semibold">Shared out before</h2></div><x-list-tools :rows="$past" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th><th>Group</th><th>Cycle</th><th class="text-right">Members</th><th class="text-right">Shares</th><th class="text-right">Profit</th><th class="text-right">Paid</th><th></th></tr></thead><tbody>
    @forelse($past as $row)<tr><td>{{ $row->shared_on->format('d M Y') }}</td><td class="font-medium">{{ $row->group->name }}</td><td>{{ $row->cycle_number }}</td><td class="text-right">{{ $row->lines_count }}</td><td class="text-right tabular-nums">{{ number_format($row->shares) }}</td><td class="text-right tabular-nums">{{ number_format($row->profit) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->paid) }}</td><td class="text-right"><a href="{{ route('vicoba.shareout', $row->group) }}#so{{ $row->id }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-hand-heart" title="Nothing was shared out yet" /></td></tr>@endforelse</tbody></table></div>@if($past->hasPages())<div class="px-5 py-4">{{ $past->links() }}</div>@endif</section>
@endif
@endsection
