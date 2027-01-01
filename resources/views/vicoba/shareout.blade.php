@extends('layouts.app')

@section('title', 'Share-Out - ' . $group->name)

@section('content')
@php $active = $group->cycle_status === 'Active'; $value = (float) $group->config['share_value']; @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])
<x-page-head title="Share-Out" :subtitle="$group->name.', cycle '.$group->cycle_number.($active ? '' : ' was shared out')" :backUrl="route('vicoba.show', $group)"><x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions></x-page-head>

@if($active)
@foreach($plan['stops'] as $stop)<p class="notice notice-warning mb-3">{{ $stop }}</p>@endforeach
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-coins" label="Shares" :value="number_format($plan['shares'])" hint2="Held by members" /><x-stat-card icon="ph-vault" label="Cash to share" :value="number_format($plan['fund'])" hint2="The loan fund" />
    <x-stat-card icon="ph-chart-line-up" :label="$plan['profit'] < 0 ? 'Loss' : 'Profit'" :value="number_format(abs($plan['profit']))" hint2="Divided by shares" /><x-stat-card icon="ph-tag" label="A share of {{ number_format($value) }} gets" :value="number_format($plan['per'], 2)" hint2="With profit or loss" />
</div>
<section class="card"><div class="card-header"><h2 class="font-semibold">If the cycle ends today</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Member</th><th class="text-right">Shares</th><th class="text-right">Owes</th><th class="text-right">Shares left</th><th class="text-right">{{ $plan['profit'] < 0 ? 'Loss' : 'Profit' }}</th><th class="text-right">Gets</th>@if($shareSocial)<th class="text-right">Social fund</th>@endif<th class="hidden print:table-cell">Signature</th></tr></thead>
    <tbody>@forelse($plan['rows'] as $row)<tr><td class="font-medium">{{ $row['member']->name }}<span class="block text-xs font-normal text-gray-500">{{ $row['member']->member_no }}</span></td><td class="text-right tabular-nums">{{ number_format($row['shares']) }}</td><td class="text-right tabular-nums {{ $row['debts'] > 0 ? 'text-red-700 font-semibold' : 'text-gray-500' }}">{{ number_format($row['debts']) }}</td><td class="text-right tabular-nums">{{ number_format($row['left']) }}</td><td class="text-right tabular-nums">{{ number_format($row['profit']) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['paid']) }}</td>@if($shareSocial)<td class="text-right tabular-nums">{{ number_format($row['social']) }}</td>@endif<td class="hidden print:table-cell w-40"></td></tr>
    @empty<tr><td colspan="8" class="text-center py-8 text-gray-500">No member holds shares.</td></tr>@endforelse</tbody>
    <tfoot><tr class="font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ number_format($plan['shares']) }}</td><td class="text-right tabular-nums">{{ number_format($plan['debts']) }}</td><td class="text-right tabular-nums">{{ number_format($plan['rows']->sum('left')) }}</td><td class="text-right tabular-nums">{{ number_format($plan['rows']->sum('profit')) }}</td><td class="text-right tabular-nums">{{ number_format($plan['rows']->sum('paid')) }}</td>@if($shareSocial)<td class="text-right tabular-nums">{{ number_format($plan['social']) }}</td>@endif<td class="hidden print:table-cell"></td></tr></tfoot>
</table></div>
@can('vicoba.decide')<form method="POST" action="{{ route('vicoba.shareout.execute', $group) }}" class="p-5 border-t border-gray-100 flex flex-wrap items-center justify-between gap-4 no-print" data-confirm="End cycle {{ $group->cycle_number }} and pay TZS {{ number_format($plan['fund'] + $plan['social']) }} to the members? This cannot be taken back.">@csrf
    <div class="text-sm max-w-2xl space-y-2"><input type="hidden" name="social" value="{{ $shareSocial ? 'share' : 'keep' }}"><p>@if($shareSocial)The social fund is divided equally: TZS {{ number_format($plan['social_each']) }} for each active member. <a class="underline" href="{{ route('vicoba.shareout', [$group, 'social' => 'keep']) }}">Keep it for the next cycle</a>@else The social fund of TZS {{ number_format($group->social_fund) }} stays with the group for the next cycle. <a class="underline" href="{{ route('vicoba.shareout', [$group, 'social' => 'share']) }}">Divide it equally instead</a>@endif</p>@if($isEarly)<label class="flex items-start gap-2"><input type="checkbox" name="early" value="1" class="mt-1" required> <span>The cycle ends on {{ $end->format('d M Y') }}. The group agreed to share out before that.</span></label>@endif @if($plan['debts'] > 0)<label class="flex items-start gap-2"><input type="checkbox" name="take_debts" value="1" class="mt-1"> <span>Take what members owe from their shares. Shares used this way earn no profit.</span></label>@endif</div>
    <button type="submit" class="kade-btn kade-btn-primary" @disabled($plan['stops'] !== [] || $plan['rows']->isEmpty())><i class="ph ph-hand-heart"></i> End the cycle and pay</button></form>@endcan
</section>
@else
<section class="card p-5 no-print flex flex-wrap items-center justify-between gap-3"><p>Cycle {{ $group->cycle_number }} is closed. Members can buy shares again after a new cycle starts.</p>@can('vicoba.decide')<form method="POST" action="{{ route('vicoba.cycle.start', $group) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary">Start cycle {{ $group->cycle_number + 1 }}</button></form>@endcan</section>
@endif

@foreach($past as $one)
<details class="card mt-4" id="so{{ $one->id }}" @if($loop->first && ! $active) open @endif><summary class="p-5 cursor-pointer font-semibold">Cycle {{ $one->cycle_number }}, shared out on {{ $one->shared_on->format('d M Y') }}: TZS {{ number_format($one->paid + $one->social_paid) }}</summary>
<div class="px-5 pb-3 no-print"><a href="{{ route('vicoba.shareout.paper', $one) }}" data-look="pdf" data-look-url="{{ route('vicoba.shareout.paper', $one) }}" data-look-name="Share-out {{ $one->share_out_no }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-pdf"></i> Paper to sign</a></div>
<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table kade-table-dense"><thead><tr><th>Member</th><th class="text-right">Shares</th><th class="text-right">Used for debts</th><th class="text-right">Profit</th><th class="text-right">Paid</th><th class="text-right">Social fund</th></tr></thead><tbody>@foreach($one->lines as $line)<tr><td>{{ $line->member_name }}</td>@foreach(['shares', 'used_for_debts', 'profit', 'paid', 'social'] as $key)<td class="text-right tabular-nums">{{ number_format($line->$key) }}</td>@endforeach</tr>@endforeach</tbody></table></div></details>
@endforeach
@endsection
