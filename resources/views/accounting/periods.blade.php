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
        <x-stat-card :icon="$icon" :label="$status" :value="number_format($periods->where('status', $status)->count())" :hint2="['Open' => 'Entries can be posted', 'Closed' => 'No new entries', 'Locked' => 'Closed for good'][$status]" />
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
                                    @if($next?->is($period))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('closePeriod')">Close</button>@endif
                                @elseif($period->status === 'Closed')
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#reopenPeriod form').action = @js(route('accounting.periods.open', $period)); document.getElementById('reopenPeriodName').textContent = @js($period->name); openModal('reopenPeriod')">Reopen</button>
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

@if($years->isNotEmpty())
@php $lastClosed = $years->whereNotNull('closing')->max('year'); @endphp
<section class="card mt-4"><div class="card-header"><div><h2 class="font-semibold">Years</h2><p class="text-sm text-gray-600">Closing a year moves its profit to kept earnings, from where dividends are paid. Nothing can be posted into it after that.</p></div></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Year</th><th class="text-right">Profit or loss (TZS)</th><th>Status</th><th></th></tr></thead><tbody>
        @foreach($years as $row)<tr><td class="font-medium">{{ $row['year'] }}</td><td class="text-right tabular-nums {{ $row['profit'] < 0 ? 'text-red-700' : '' }}">{{ number_format($row['profit']) }}</td>
            <td>@if($row['closing'])<span class="badge badge-gray">Closed</span> <span class="text-sm text-gray-600">{{ $row['closing']->created_at->format('d M Y') }}, {{ $row['closing']->author?->name }}{{ $row['closing']->to_reserve > 0 ? ', TZS '.number_format($row['closing']->to_reserve).' to the reserve' : '' }}</span>@elseif($lastClosed && $row['year'] < $lastClosed)<span class="badge badge-gray">Closed with {{ $lastClosed }}</span>@else<span class="badge badge-{{ $row['year'] === today()->year ? 'green' : 'amber' }}">{{ $row['year'] === today()->year ? 'Running' : 'Not closed' }}</span>@endif</td>
            <td class="text-right">@if($row['closing'] && $row['year'] === $lastClosed)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#reopenYear form').action = @js(route('accounting.years.reopen', $row['closing'])); openModal('reopenYear')">Open again</button>@elseif(! $row['closing'] && $row['year'] < today()->year && $row['year'] > (int) $lastClosed)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.getElementById('close_year').value = {{ $row['year'] }}; document.getElementById('close_year_name').textContent = {{ $row['year'] }}; openModal('closeYear')">Close the year</button>@endif</td></tr>@endforeach
    </tbody></table></div></section>
<x-modal id="closeYear" icon="ph-lock-key" title="Close the year"><form method="POST" action="{{ route('accounting.years.close') }}" class="space-y-4">@csrf<input type="hidden" id="close_year" name="year"><p class="text-sm">Income and expenses up to the end of <strong id="close_year_name"></strong> go back to zero, and the difference goes to kept earnings. Years before it that were not closed go along.</p>
    <x-field label="Part of the profit for the reserve (%)" name="reserve" hint="As your rules or your regulator ask. 0 when there is none."><x-form.input type="number" id="reserve" name="reserve" min="0" max="100" step="any" value="0" /></x-field>@include('insurer._buttons', ['modal' => 'closeYear', 'label' => 'Close the year'])</form></x-modal>
<x-modal id="reopenYear" icon="ph-lock-key-open" title="Open the year again"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Reason" name="reopen_reason" required><x-form.input id="reopen_reason" name="reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'reopenYear', 'label' => 'Open again'])</form></x-modal>
@endif

@if($next)
@php $mustWait = collect($checklist)->contains(fn ($row) => $row['must'] && ! $row['is_done']); @endphp
<x-modal id="closePeriod" icon="ph-lock-simple" title="Close {{ $next->name }}" subtitle="Nothing can be posted into it after that">
    <form method="POST" action="{{ route('accounting.periods.close', $next) }}" class="space-y-4">
        @csrf
        <ul class="divide-y divide-[#EDF0F9]">
            @foreach($checklist as $row)
                <li class="flex items-start gap-3 py-2.5">
                    <i class="ph-fill {{ $row['is_done'] ? 'ph-check-circle text-[#1B7F52]' : ($row['must'] ? 'ph-x-circle text-[#C8432B]' : 'ph-warning-circle text-[#B7791F]') }} text-xl shrink-0" aria-hidden="true"></i>
                    <div class="min-w-0 text-sm"><p class="font-medium text-gray-900">{{ $row['what'] }}</p>@if($row['detail'])<p class="text-gray-600">{{ $row['detail'] }} @if($row['link'])<a href="{{ $row['link'] }}" class="text-[#4E5186] underline">Open</a>@endif</p>@endif</div>
                </li>
            @endforeach
        </ul>
        <p class="text-sm text-gray-600">{{ $mustWait ? 'What is marked in red has to be done first.' : 'What is marked in amber can stay open. It is then written in the audit log with your name.' }}</p>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('closePeriod')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" @disabled($mustWait)>Close period</button></div>
    </form>
</x-modal>
@endif

<x-modal id="reopenPeriod" icon="ph-lock-simple-open" title="Open the period again">
    <form method="POST" action="" class="space-y-4">
        @csrf
        <p class="text-sm">Entries can then be posted into <strong id="reopenPeriodName"></strong> again, and reports already given out may change.</p>
        <x-field label="Reason" name="reopen_period_reason" required><x-form.input id="reopen_period_reason" name="reason" maxlength="255" required /></x-field>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('reopenPeriod')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Open again</button></div>
    </form>
</x-modal>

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
