@extends('layouts.app')

@section('title', 'Cashier Till - FedhaDesk')

@section('content')
@php use App\Support\Money; $user = auth()->user(); @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Cashier till" subtitle="Cash each cashier starts with, handles and counts at the end of the day">
    @can('settings.manage')
        <x-slot:actions>
            <form method="POST" action="{{ route('accounting.till.rule') }}">
                @csrf <input type="hidden" name="required" value="{{ $required ? 0 : 1 }}">
                <button class="kade-btn kade-btn-outline"><i class="ph {{ $required ? 'ph-lock-open' : 'ph-lock' }}"></i> {{ $required ? 'Stop requiring a till' : 'Require a till for cash' }}</button>
            </form>
        </x-slot:actions>
    @endcan
</x-page-head>

@if($user->can('till.use') && $user->institution_id)
<section class="card p-5 mb-4">
    @if($mine)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-semibold">Your till is open</h2>
                <p class="text-sm text-gray-600">Since {{ $mine->opened_at->format('d M Y, H:i') }}, starting with TZS {{ number_format($mine->opening_amount) }}</p>
            </div>
            <p class="text-right"><span class="block text-sm text-gray-600">Should be in the drawer</span><strong class="text-2xl tabular-nums">TZS {{ number_format($expected) }}</strong></p>
            <div class="flex gap-2">
                <a href="{{ route('accounting.till.show', $mine) }}" class="kade-btn kade-btn-outline">Movements</a>
                <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('closeTill')"><i class="ph ph-lock-key"></i> Count and close</button>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('accounting.till.open') }}" class="flex flex-wrap items-end gap-4">
            @csrf
            <div class="w-full sm:w-64"><x-field label="Cash you start with (TZS)" name="opening_amount" required><x-form.input type="number" id="opening_amount" name="opening_amount" min="0" step="any" value="{{ old('opening_amount', $last?->counted_amount) }}" required /></x-field></div>
            <button class="kade-btn kade-btn-primary"><i class="ph ph-lock-key-open"></i> Open till</button>
            @if($last)<p class="text-sm text-gray-600">You closed the last one on {{ $last->closed_at->format('d M Y') }} with TZS {{ number_format($last->counted_amount) }}.</p>@endif
        </form>
    @endif
</section>
@endif

@if($open->isNotEmpty())
<section class="card mb-4">
    <div class="card-header"><h2 class="font-semibold">Open now</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Cashier</th><th>Branch</th><th>Opened</th><th class="text-right">Started with</th><th class="text-right">Should hold now</th><th></th></tr></thead>
            <tbody>@foreach($open as $row)
                <tr><td class="font-medium">{{ $row['session']->user?->name }}</td><td>{{ $row['session']->branch?->name ?? '—' }}</td><td>{{ $row['session']->opened_at->format('d M, H:i') }}</td><td class="text-right tabular-nums">{{ number_format($row['session']->opening_amount) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['expected']) }}</td><td class="text-right"><a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('accounting.till.show', $row['session']) }}">View</a></td></tr>
            @endforeach</tbody>
        </table>
    </div>
</section>
@endif

<x-period-filter :period="$period" route="accounting.till" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-cash-register" label="Tills closed" :value="number_format($sessions->total())" hint2="In this time" />
    <x-stat-card icon="ph-trend-down" label="Cash short" :value="Money::short(abs($short))" hint2="Less money than expected" />
    <x-stat-card icon="ph-trend-up" label="Cash over" :value="Money::short($over)" hint2="More money than expected" />
    <x-stat-card icon="ph-lock-simple-open" label="Open now" :value="number_format(max($open->count(), $mine ? 1 : 0))" hint2="Drawers in use now" />
</div>

<section class="card">
    <x-list-tools :rows="$sessions" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Cashier</th><th>Closed</th><th class="text-right">Expected</th><th class="text-right">Counted</th><th class="text-right">Difference</th><th>Checked by</th><th></th></tr></thead>
            <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td><span class="font-medium">{{ $session->user?->name }}</span><span class="block text-xs text-gray-600">{{ $session->branch?->name }}</span></td>
                        <td>{{ $session->closed_at->format('d M Y, H:i') }}</td>
                        <td class="text-right tabular-nums">{{ number_format($session->expected_amount) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($session->counted_amount) }}</td>
                        <td class="text-right tabular-nums font-semibold {{ $session->difference < 0 ? 'text-red-700' : '' }}">{{ $session->difference == 0 ? '0' : ($session->difference > 0 ? '+' : '').number_format($session->difference) }}</td>
                        <td>{{ $session->reviewer?->name ?? 'Not checked' }}</td>
                        <td class="text-right"><a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('accounting.till.show', $session) }}">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="ph-cash-register" title="No till closed in this period" subtitle="A cashier opens a till in the morning and counts it at the end of the day." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($sessions->hasPages())<div class="px-5 py-4">{{ $sessions->links() }}</div>@endif
</section>

@if($mine)
<x-modal id="closeTill" icon="ph-lock-key" title="Count and close" subtitle="Count the cash in the drawer before you type it">
    <form method="POST" action="{{ route('accounting.till.close', $mine) }}" class="space-y-4">
        @csrf
        <x-field label="Cash counted (TZS)" name="counted_amount" required><x-form.input type="number" id="counted_amount" name="counted_amount" min="0" step="any" value="{{ old('counted_amount') }}" required /></x-field>
        <x-field label="Reason, if the count differs" name="note"><x-form.textarea id="note" name="note" rows="2" maxlength="255">{{ old('note') }}</x-form.textarea></x-field>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('closeTill')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Close till</button></div>
    </form>
</x-modal>
@if(old('counted_amount') !== null)@push('scripts')<script>openModal('closeTill');</script>@endpush @endif
@endif
@endsection
