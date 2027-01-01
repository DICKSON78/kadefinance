@extends('layouts.app')

@section('title', 'Written by customers - FedhaDesk')

@section('content')
@php use App\Models\Insurance\LossReport; use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Written by Customers" subtitle="Losses customers reported on their own page" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-device-mobile" label="To answer" :value="number_format($counts[LossReport::NEW] ?? 0)" :hint2="$oldest ? 'The first since '.\Carbon\CarbonImmutable::parse($oldest)->format('d M Y') : 'Nobody waits'" />
    <x-stat-card icon="ph-coins" label="They estimate" :value="Money::short($waiting)" hint2="Not set aside yet" />
    <x-stat-card icon="ph-first-aid-kit" label="Became claims" :value="number_format($counts[LossReport::REGISTERED] ?? 0)" hint2="Registered by the office" />
    <x-stat-card icon="ph-x-circle" label="Closed" :value="number_format($counts[LossReport::CLOSED] ?? 0)" hint2="Answered, no claim" />
</div>
<div class="flex flex-wrap gap-2 mb-4">@foreach([LossReport::NEW => 'To answer', LossReport::REGISTERED => 'Became claims', LossReport::CLOSED => 'Closed', 'all' => 'All'] as $value => $label)<a href="{{ route('ins.reported', ['status' => $value]) }}" class="kade-chip {{ $status === $value ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$reports" /><div class="overflow-x-auto"><table class="kade-table">
    <thead><tr><th>Customer</th><th>Policy</th><th>Loss</th><th class="text-right">Estimate</th><th>Sent</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($reports as $report)<tr>
        <td><x-person :of="$report->policy->customer" :sub="$report->policy->customer->phone" /></td>
        <td class="whitespace-nowrap"><a href="{{ route('ins.policies.show', $report->policy) }}" class="font-medium hover:underline">{{ $report->policy->policy_no }}</a><span class="block text-xs text-gray-600">{{ $report->item ? trim($report->item->description.' '.$report->item->identifier) : $report->policy->product->name }}</span></td>
        <td class="min-w-56">{{ $report->cause }}<span class="block text-xs text-gray-600">{{ $report->loss_on->format('d M Y') }}{{ $report->place ? ', '.$report->place : '' }}</span><span class="block text-xs text-gray-600">{{ Str::limit($report->description, 120) }}</span></td>
        <td class="text-right tabular-nums">{{ number_format($report->estimate) }}</td><td class="whitespace-nowrap">{{ $report->created_at->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $report->created_at->format('H:i') }}</span></td>
        <td><span class="badge badge-{{ $report->tone() }}">{{ $report->status }}</span>@if($report->answer)<span class="block text-xs text-gray-600 max-w-48">{{ $report->answer }}</span>@endif</td>
        <td class="text-right whitespace-nowrap">@if($report->status === LossReport::NEW)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('close{{ $report->id }}')">Close</button> <a href="{{ route('ins.claims.create', ['report' => $report->id]) }}" class="kade-btn kade-btn-primary kade-btn-sm">Register</a>@elseif($report->claim)<a href="{{ route('ins.claims.show', $report->claim) }}" class="kade-btn kade-btn-outline kade-btn-sm">{{ $report->claim->claim_no }}</a>@endif</td>
    </tr>@empty<tr><td colspan="7"><x-empty icon="ph-device-mobile" title="Nothing here" subtitle="Customers report a loss on their page once it is open in Settings." /></td></tr>@endforelse</tbody>
</table></div>@if($reports->hasPages())<div class="p-4">{{ $reports->links() }}</div>@endif</section>
@foreach($reports->where('status', LossReport::NEW) as $report)
    <x-modal id="close{{ $report->id }}" icon="ph-x-circle" title="Close without a claim" subtitle="{{ $report->policy->customer->name }}, {{ $report->policy->policy_no }}"><form method="POST" action="{{ route('ins.reported.close', $report) }}" class="space-y-4">@csrf
        <x-field label="Answer to the customer" name="answer{{ $report->id }}" required hint="They read it on their page"><x-form.textarea id="answer{{ $report->id }}" name="answer" rows="3" maxlength="500" required></x-form.textarea></x-field>
        @include('insurer._buttons', ['modal' => 'close'.$report->id, 'label' => 'Close it'])</form></x-modal>
@endforeach
@endsection
