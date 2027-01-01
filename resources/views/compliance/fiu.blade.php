@extends('layouts.app')
@section('title', 'FIU report - FedhaDesk')
@section('content')
@php $days = ['from' => $from, 'to' => $to]; $notFiled = $suspicions->where('status', '!=', 'Filed')->count(); @endphp
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="FIU report" subtitle="Everything the Financial Intelligence Unit has to hear of, in one file"><x-slot:actions><a href="{{ route('compliance.fiu_export', $days) }}" class="kade-btn kade-btn-primary"><i class="ph ph-download-simple"></i> Download the file</a></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    @foreach($parts as [$kind, $label, $icon, $rows])<x-stat-card :icon="$icon" :label="$label" :value="number_format($rows->count())" :hint2="\App\Support\Money::short($rows->sum('amount')).' in all'" />@endforeach
    <x-stat-card icon="ph-eye" label="Suspicions" :value="number_format($suspicions->count())" :hint2="$notFiled ? $notFiled.' not filed' : 'All are filed'" />
    <x-stat-card icon="ph-gauge" label="Cash limit" :value="\App\Support\Money::short($limits['cash'])" :hint2="'Transfers '.\App\Support\Money::short($limits['transfer'])" />
</div>
<form method="GET" class="flex flex-wrap items-end gap-3 mb-4"><div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ $from }}" /></div><div><label class="form-label" for="to">To</label><x-form.input type="date" id="to" name="to" value="{{ $to }}" /></div><button type="submit" class="kade-btn kade-btn-outline">Show</button></form>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>What</th><th>Time the law gives</th><th class="text-right">Found</th><th class="text-right">Sent</th><th class="text-right">Left</th><th></th></tr></thead><tbody>
    @foreach($parts as [$kind, $label, $icon, $rows])@php $sent = $rows->whereNotNull('filing')->count(); @endphp<tr><td class="font-medium">{{ $label }}</td><td>5 working days</td><td class="text-right">{{ $rows->count() }}</td><td class="text-right">{{ $sent }}</td><td class="text-right font-semibold">{{ $rows->count() - $sent }}</td><td class="text-right"><a href="{{ route('compliance.ctr', $days + ['kind' => $kind]) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>@endforeach
    <tr><td class="font-medium">Suspicions</td><td>24 hours</td><td class="text-right">{{ $suspicions->count() }}</td><td class="text-right">{{ $suspicions->count() - $notFiled }}</td><td class="text-right font-semibold">{{ $notFiled }}</td><td class="text-right"><a href="{{ route('compliance.str') }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
</tbody></table></div></section>
@endsection
