@extends('layouts.app')

@section('title', 'Attendance - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Attendance" :subtitle="'Since '.$since->format('d M Y').', in '.$held.' meetings where it was marked'">
    <x-slot:actions>@include('vicoba._picker')<form method="GET" class="no-print">@if(request('group'))<input type="hidden" name="group" value="{{ request('group') }}">@endif<x-form.select name="months" aria-label="Time">@foreach([1 => 'Last month', 3 => 'Last 3 months', 6 => 'Last 6 months', 12 => 'Last year'] as $months => $label)<option value="{{ $months }}" @selected((int) request('months', 3) === $months)>{{ $label }}</option>@endforeach</x-form.select></form></x-slot:actions>
</x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">@foreach(['Present' => 'ph-user-check', 'Late' => 'ph-clock-countdown', 'Absent' => 'ph-user-minus', 'Excused' => 'ph-hand-palm'] as $status => $icon)<x-stat-card :icon="$icon" :label="$status" :value="number_format($totals->get($status, 0))" :hint2="\App\Support\Money::share($totals->get($status, 0), $totals->sum(), 'of all marks')" />@endforeach</div>
<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Member</th>@unless($chosen)<th>Group</th>@endunless @foreach(\App\Models\VicobaAttendance::STATUSES as $status)<th class="text-right">{{ $status }}</th>@endforeach<th>Came</th></tr></thead>
    <tbody>@forelse($rows as $row)<tr><td><a href="{{ route('vicoba.passbook', $row['member']->id) }}" class="font-medium hover:underline">{{ $row['member']->name }}</a></td>@unless($chosen)<td>{{ $row['member']->group->name }}</td>@endunless
        @foreach(\App\Models\VicobaAttendance::STATUSES as $status)<td class="text-right tabular-nums">{{ $row['marks']->get($status, 0) }}</td>@endforeach
        <td>@if($row['rate'] === null)<span class="text-gray-500">Not marked yet</span>@else<div class="flex items-center gap-2"><div class="progress w-24"><div class="progress-fill" style="width:{{ $row['rate'] }}%;background:{{ $row['rate'] < 75 ? '#F69872' : '#8FC1E3' }}"></div></div>{{ $row['rate'] }}%</div>@endif</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-user-check" title="No members yet" /></td></tr>@endforelse</tbody>
</table></div></section>
@endif
@endsection
