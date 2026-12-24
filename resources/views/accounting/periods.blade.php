@extends('layouts.app')

@section('title', 'Accounting Periods - FedhaDesk')

@section('content')
@php $badges = ['Open' => 'green', 'Closed' => 'amber', 'Locked' => 'gray']; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Accounting Periods" subtitle="Close a month once its figures are final. Nothing can be posted into it after that.">
    <x-slot:actions>
        @unless($currentPeriod)
            <form method="POST" action="{{ route('accounting.periods.current') }}">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-calendar-check"></i> Open {{ now()->format('F Y') }}</button></form>
        @endunless
        <button type="button" class="kade-btn {{ $currentPeriod ? 'kade-btn-primary' : 'kade-btn-outline' }}" onclick="openModal('periodModal')"><i class="ph ph-plus"></i> New period</button>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-calendar-check" label="Current period" :value="$currentPeriod?->name ?? 'None open'" :hint2="$currentPeriod ? 'Until '.$currentPeriod->end_date->format('d M Y') : 'Open this month to keep the books in order'" />
    @foreach(['Open' => 'ph-lock-simple-open', 'Closed' => 'ph-lock-simple', 'Locked' => 'ph-lock-key'] as $status => $icon)
        <x-stat-card :icon="$icon" :label="$status" :value="number_format($periods->where('status', $status)->count())" />
    @endforeach
</div>

<section class="card">
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Period</th><th>Dates</th><th>Status</th><th>Closed on</th><th>Notes</th><th></th></tr></thead>
            <tbody>
                @forelse($periods as $period)
                    <tr>
                        <td class="font-medium">{{ $period->name }}</td>
                        <td>{{ $period->start_date?->format('d M Y') }} to {{ $period->end_date?->format('d M Y') }}</td>
                        <td><span class="badge badge-{{ $badges[$period->status] ?? 'gray' }}">{{ $period->status }}</span></td>
                        <td>{{ $period->closed_at ? \Carbon\Carbon::parse($period->closed_at)->format('d M Y') : '' }}</td>
                        <td class="!whitespace-normal">{{ $period->notes }}</td>
                        <td>
                            <div class="flex justify-end gap-2">
                                @if($period->status === 'Open')
                                    <form method="POST" action="{{ route('accounting.periods.close', $period) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs" data-confirm="Close {{ $period->name }}? Nothing can be posted into it until it is reopened.">Close</button></form>
                                @elseif($period->status === 'Closed')
                                    <form method="POST" action="{{ route('accounting.periods.open', $period) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs" data-confirm="Reopen {{ $period->name }}?">Reopen</button></form>
                                    <form method="POST" action="{{ route('accounting.periods.lock', $period) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs" data-confirm="Lock {{ $period->name }}? A locked period can never be reopened.">Lock</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="ph-calendar-blank" title="No periods yet" subtitle="Open this month to begin." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<x-modal id="periodModal" icon="ph-calendar-plus" title="New period">
    <form method="POST" action="{{ route('accounting.periods.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="period_name">Name <span class="req">*</span></label><x-form.input id="period_name" name="name" required placeholder="{{ now()->format('F Y') }}" /></div>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="form-label" for="start_date">First day <span class="req">*</span></label><x-form.input type="date" id="start_date" name="start_date" required /></div>
            <div><label class="form-label" for="end_date">Last day <span class="req">*</span></label><x-form.input type="date" id="end_date" name="end_date" required /></div>
        </div>
        <div><label class="form-label" for="notes">Notes</label><x-form.textarea id="notes" name="notes" rows="2"></x-form.textarea></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('periodModal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Create period</button></div>
    </form>
</x-modal>
@endsection
