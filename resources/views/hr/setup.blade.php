@extends('layouts.app')

@section('title', 'HR and payroll setup - FedhaDesk')

@section('content')
@php use App\Support\PayRules; $next = $holidays->first(fn ($day) => $day->ends_on->gte(today())); @endphp
@include('partials.module-tabs', ['module' => 'hr'])
<x-page-head title="Setup" subtitle="How pay is worked out here" />

<x-stat-cards :cards="[
    ['ph-calendar-dots', 'Working week', $settings['week'].' days', $settings['week'] == 5 ? 'Monday to Friday' : 'Monday to Saturday'],
    ['ph-shield-check', 'Lowest pay', 'TZS '.number_format(PayRules::MINIMUM[$settings['sector']][1]), 'A month of 45 hours a week'],
    ['ph-confetti', 'Holidays', number_format($holidays->count()), $next ? 'The next is '.$next->starts_on->format('d M') : 'None ahead'],
    ['ph-graduation-cap', 'HESLB is paid by', 'Day '.$settings['heslb_day'], 'Of the month after'],
]" />

<div class="grid lg:grid-cols-2 gap-4 items-start">
    <x-section icon="ph-gear-six" title="Rules of pay">
        <form method="POST" action="{{ route('hr.setup.update') }}" class="space-y-4">@csrf
            <x-field label="Working days in a week" name="week" required hint="An employee with another week can have it on the staff file"><x-form.select id="week" name="week">@foreach([5 => 'Five, Monday to Friday', 6 => 'Six, Monday to Saturday'] as $days => $label)<option value="{{ $days }}" @selected($settings['week'] == $days)>{{ $label }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Sector of the minimum wage order" name="sector" required hint="Order of 2025, in force since 1 January 2026"><x-form.select id="sector" name="sector">@foreach(PayRules::MINIMUM as $key => [$name, $least])<option value="{{ $key }}" @selected($settings['sector'] === $key)>{{ $name }}, TZS {{ number_format($least) }}</option>@endforeach</x-form.select></x-field>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Statutory interest rate (%)" name="loan_rate" hint="Published by TRA. A staff loan below it is taxed. Without it no loan is taxed."><x-form.input type="number" id="loan_rate" name="loan_rate" min="0" max="100" step="0.01" :value="old('loan_rate', $settings['loan_rate'])" /></x-field>
                <x-field label="Day HESLB is paid" name="heslb_day" required hint="Of the month after the salary"><x-form.input type="number" id="heslb_day" name="heslb_day" min="1" max="31" :value="old('heslb_day', $settings['heslb_day'])" required /></x-field>
            </div>
            <div class="flex justify-end"><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
        </form>
    </x-section>
    <section class="card min-w-0">
        <div class="card-header"><div><h2 class="font-semibold">Holidays of {{ today()->year }}</h2><p class="text-sm text-gray-600">Nobody loses pay for these days</p></div>
            @can('settings.manage')<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('addHoliday')"><i class="ph ph-plus"></i> Add</button>@endcan</div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Holiday</th><th>Day</th><th>Branch</th><th></th></tr></thead><tbody>
            @forelse($holidays as $holiday)<tr><td class="font-medium">{{ $holiday->name }}</td><td class="whitespace-nowrap">{{ $holiday->starts_on->format('D d M Y') }}{{ $holiday->ends_on->isSameDay($holiday->starts_on) ? '' : ' to '.$holiday->ends_on->format('d M') }}</td><td>{{ $holiday->branch?->name ?? 'All' }}</td>
                <td class="text-right">@can('settings.manage')<form method="POST" action="{{ route('working_days.holidays.destroy', $holiday) }}" data-confirm="Remove {{ $holiday->name }}?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" aria-label="Remove {{ $holiday->name }}"><i class="ph ph-trash"></i></button></form>@endcan</td></tr>
            @empty<tr><td colspan="4"><x-empty icon="ph-confetti" title="No holidays written yet" subtitle="Add the public holidays, also those that follow the moon once they are announced." /></td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>

@can('settings.manage')
<x-modal id="addHoliday" icon="ph-confetti" title="Add a holiday" subtitle="Loan installments that fall on it move too">
    <form method="POST" action="{{ route('working_days.holidays.store') }}" class="space-y-4">@csrf
        <x-field label="Name" name="h_name" required><x-form.input id="h_name" name="name" maxlength="255" required /></x-field>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="First day" name="h_from" required><x-form.input type="date" id="h_from" name="starts_on" required /></x-field><x-field label="Last day" name="h_to" hint="If it is longer than a day"><x-form.input type="date" id="h_to" name="ends_on" /></x-field></div>
        @include('insurer._buttons', ['modal' => 'addHoliday', 'label' => 'Add'])
    </form>
</x-modal>
@endcan
@endsection
