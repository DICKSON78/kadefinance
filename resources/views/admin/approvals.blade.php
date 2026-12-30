@extends('layouts.app')

@section('title', 'Approvals - FedhaDesk')

@section('content')
@php
    $user = auth()->user();
    $decides = $user->can('approvals.decide');
    $sets = $user->can('settings.manage');
    $colors = ['Agreed' => 'green', 'Refused' => 'red', 'Taken back' => 'gray'];
@endphp
@if($decides)@include('partials.module-tabs', ['module' => 'admin'])@endif
<x-page-head title="Approvals" :subtitle="$decides ? 'Work a colleague did that needs a second person' : 'What you sent to a second person'" />

<x-stat-cards :cards="$cards" />

<section class="card mb-4 min-w-0">
    <div class="card-header"><h2 class="font-semibold">Waiting</h2><span class="badge badge-{{ $waiting->isEmpty() ? 'gray' : 'amber' }}">{{ $waiting->count() }}</span></div>
    <div class="divide-y divide-gray-100">
        @forelse($waiting as $held)
            @php $own = $held->made_by === $user->id; @endphp
            <div class="p-5 grid lg:grid-cols-[minmax(0,1fr)_auto] gap-4 {{ (int) request('open') === $held->id ? 'bg-[#EDF0F9]' : '' }}" id="held{{ $held->id }}">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $held->label() }}@if($held->amount !== null)<span class="tabular-nums">, TZS {{ number_format($held->amount) }}</span>@endif</p>
                    <p class="text-sm text-gray-600 mt-0.5">{{ $held->subject ? $held->subject.', ' : '' }}asked by {{ $own ? 'you' : $held->maker?->name }}, {{ $held->created_at->format('d M Y H:i') }}@if($held->from_path) <a href="{{ $held->from_path }}" class="text-[#4E5186] underline ml-1">Open the page</a>@endif</p>
                    @if($held->details())<dl class="grid sm:grid-cols-2 xl:grid-cols-3 gap-x-6 gap-y-1 mt-3 text-sm">
                        @foreach($held->details() as $name => $value)<div class="flex gap-2 min-w-0"><dt class="text-gray-600 shrink-0">{{ $name }}</dt><dd class="font-medium break-words min-w-0">{{ $value }}</dd></div>@endforeach
                    </dl>@endif
                </div>
                <div class="flex items-start gap-2">
                    @if($own)
                        <form method="POST" action="{{ route('approvals.refuse', $held) }}" data-confirm="Take this back?">@csrf<button type="submit" class="kade-btn kade-btn-outline">Take back</button></form>
                    @elseif($decides)
                        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('refuse{{ $held->id }}')">Refuse</button>
                        <form method="POST" action="{{ route('approvals.agree', $held) }}" data-confirm="Agree to: {{ $held->describe() }}?">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Agree</button></form>
                        <x-modal id="refuse{{ $held->id }}" icon="ph-x-circle" title="Refuse">
                            <form method="POST" action="{{ route('approvals.refuse', $held) }}" class="space-y-4">
                                @csrf
                                <x-field label="Why" name="note" required><x-form.input id="note{{ $held->id }}" name="note" maxlength="255" required /></x-field>
                                <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('refuse{{ $held->id }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Refuse</button></div>
                            </form>
                        </x-modal>
                    @endif
                </div>
            </div>
        @empty
            <x-empty icon="ph-check-square-offset" title="Nothing is waiting" :subtitle="$rules === [] && $sets ? 'Choose below what needs a second person.' : 'You will be told when something comes.'" />
        @endforelse
    </div>
</section>

@if($sets)
<section class="card mb-4" id="rules">
    <div class="card-header"><div><h2 class="font-semibold">What needs a second person</h2><p class="text-sm text-gray-600">{{ $deciders->count() }} {{ $deciders->count() === 1 ? 'person' : 'people' }} can agree: {{ $deciders->pluck('name')->implode(', ') }}. Nobody can agree to their own work.</p></div></div>
    <form method="POST" action="{{ route('approvals.rules') }}" class="p-5">
        @csrf
        <div class="grid lg:grid-cols-2 gap-x-8 divide-y divide-gray-100 lg:divide-y-0">
            @foreach($actions as $name => $action)
                <div class="flex flex-wrap items-center justify-between gap-2 py-2 min-h-14" x-data="{ on: @js(isset($rules[$name])) }">
                    <label class="flex items-center gap-2.5 text-sm"><input type="checkbox" name="on[]" value="{{ $name }}" x-model="on" @checked(isset($rules[$name]))> {{ $action['label'] }}</label>
                    @isset($action['amount'])<span class="flex items-center gap-2 text-sm text-gray-600" x-show="on" @if(! isset($rules[$name])) x-cloak @endif>from TZS <x-form.input type="number" min="0" step="1" name="from[{{ $name }}]" value="{{ ($rules[$name] ?? 0) ?: '' }}" placeholder="0" class="!w-32 !py-1.5 text-right" aria-label="{{ $action['label'] }}, from amount" /></span>@endisset
                </div>
            @endforeach
        </div>
        <div class="flex justify-end mt-4"><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
    </form>
</section>
@endif

<section class="card min-w-0">
    <div class="card-header"><h2 class="font-semibold">Decided</h2></div>
    <x-list-tools :rows="$decided" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Date</th><th>What</th><th class="text-right">Amount</th><th>Asked by</th><th>Decided by</th><th>Answer</th></tr></thead>
        <tbody>@forelse($decided as $held)
            <tr><td>{{ $held->decided_at?->format('d M Y H:i') }}</td><td class="!whitespace-normal min-w-48 font-medium">{{ $held->label() }}<span class="block text-xs font-normal text-gray-600">{{ $held->subject }}</span></td>
                <td class="text-right tabular-nums">{{ $held->amount !== null ? number_format($held->amount) : '' }}</td><td>{{ $held->maker?->name }}</td><td>{{ $held->decider?->name }}</td>
                <td class="!whitespace-normal"><span class="badge badge-{{ $colors[$held->status] ?? 'gray' }}">{{ $held->status }}</span>@if($held->note)<span class="block text-xs text-gray-600 mt-1">{{ $held->note }}</span>@endif</td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-clock-counter-clockwise" title="Nothing decided yet" /></td></tr>@endforelse</tbody>
    </table></div>
    @if($decided->hasPages())<div class="px-5 py-4">{{ $decided->links() }}</div>@endif
</section>
@endsection
