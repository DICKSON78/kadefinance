@extends('layouts.app')

@section('title', 'Leaving, '.$employee->full_name.' - FedhaDesk')

@section('content')
<x-page-head title="{{ $employee->full_name }} leaves" subtitle="Started {{ $employee->joining_date->format('d M Y') }}, basic salary TZS {{ number_format($employee->basic_salary) }}" :backUrl="route('hr.staff.show', $employee)" />

<div class="grid lg:grid-cols-[20rem_minmax(0,1fr)] gap-4 items-start">
    <form data-manual method="GET" class="card p-5 space-y-4">
        <h2 class="font-semibold">1. How the work ends</h2>
        <x-field label="Last working day" name="last_day" required><x-form.input type="date" id="last_day" name="last_day" value="{{ $chosen['last_day'] }}" min="{{ $employee->joining_date->toDateString() }}" required /></x-field>
        <x-field label="Reason" name="kind" required><x-form.select id="kind" name="kind">@foreach(array_keys(\App\Services\StaffExit::KINDS) as $kind)<option @selected($chosen['kind'] === $kind)>{{ $kind }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Notice" name="notice" required><x-form.select id="notice" name="notice">@foreach(\App\Services\StaffExit::NOTICE as $key => $label)<option value="{{ $key }}" @selected($chosen['notice'] === $key)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Working days a week" name="days" required><x-form.select id="days" name="days">@foreach([5, 6] as $days)<option @selected((int) $chosen['days'] === $days)>{{ $days }}</option>@endforeach</x-form.select></x-field>
        <button type="submit" class="kade-btn kade-btn-outline w-full"><i class="ph ph-calculator"></i> Work out the dues</button>
    </form>

    <form method="POST" action="{{ route('hr.staff.leave', $employee) }}" class="card p-5" data-confirm="Save that {{ $employee->full_name }} leaves after {{ \Carbon\Carbon::parse($chosen['last_day'])->format('d M Y') }}?">
        @csrf
        @foreach($chosen as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <h2 class="font-semibold">2. Final dues</h2>
        <p class="text-sm text-gray-600 mt-1">Added to the salary of {{ \Carbon\Carbon::parse($chosen['last_day'])->format('F Y') }}, which pays only the days worked. Correct an amount if the contract gives more.</p>
        <div class="divide-y divide-gray-100 mt-3">
            @foreach($dues['amounts'] as $kind => $amount)
                <div class="grid sm:grid-cols-[minmax(0,1fr)_12rem] gap-2 items-center py-3">
                    <label for="due{{ $loop->index }}" class="text-sm"><span class="font-medium">{{ $kind }}</span><span class="block text-xs text-gray-600">{{ $dues['notes'][$kind] }}</span></label>
                    <x-form.input type="number" step="0.01" min="0" id="due{{ $loop->index }}" name="amounts[{{ $kind }}]" value="{{ old('amounts.'.$kind, $amount ?: '') }}" placeholder="0" class="text-right" />
                </div>
            @endforeach
            @if($advances > 0)<p class="py-3 text-sm flex justify-between gap-3"><span>Salary advances still owed, taken from the last salary</span><strong class="tabular-nums">{{ number_format($advances) }}</strong></p>@endif
            @if($assets->isNotEmpty())<p class="py-3 text-sm"><span class="font-medium">Office property to hand back:</span> {{ $assets->map(fn ($asset) => trim($asset->name.' '.$asset->asset_no))->implode(', ') }}</p>@endif
        </div>
        <x-field label="Note" name="reason"><x-form.input id="reason" name="reason" maxlength="255" value="{{ old('reason', $employee->exit_reason) }}" /></x-field>
        <p class="text-sm text-gray-600 mt-3">After the last day the employee is taken off the active staff{{ $employee->user_id ? ' and their login is closed' : '' }}.</p>
        <div class="flex justify-end gap-3 mt-4"><a href="{{ route('hr.staff.show', $employee) }}" class="kade-btn kade-btn-outline">Cancel</a><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
    </form>
</div>
@endsection
