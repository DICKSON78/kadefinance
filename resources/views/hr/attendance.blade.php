@extends('layouts.app')

@section('title', 'Attendance - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

<x-page-head title="Attendance" :subtitle="$day->format('l, d F Y')">
    <x-slot:actions>
        <form method="GET" class="flex items-center gap-2">
            <a href="{{ route('hr.attendance', ['day' => $day->subDay()->toDateString()]) }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="Day before"><i class="ph ph-caret-left"></i></a>
            <x-form.input type="date" name="day" value="{{ $day->toDateString() }}" max="{{ today()->toDateString() }}" aria-label="Day" />
            @unless($day->isToday())<a href="{{ route('hr.attendance', ['day' => $day->addDay()->toDateString()]) }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="Day after"><i class="ph ph-caret-right"></i></a>@endunless
        </form>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-user-check" label="Present" :value="number_format($entries->where('status', 'Present')->count())" :hint2="\App\Support\Money::share($entries->where('status', 'Present')->count(), $entries->count(), 'of those recorded')" />
    <x-stat-card icon="ph-clock-countdown" label="Late" :value="number_format($entries->where('status', 'Late')->count())" :hint2="\App\Support\Money::share($entries->where('status', 'Late')->count(), $entries->count(), 'of those recorded')" />
    <x-stat-card icon="ph-user-minus" label="Absent" :value="number_format($entries->where('status', 'Absent')->count())" :hint2="\App\Support\Money::share($entries->where('status', 'Absent')->count(), $entries->count(), 'of those recorded')" />
    <x-stat-card icon="ph-calendar-minus" label="On leave" :value="number_format($away->count())" hint2="Their leave is approved" />
</div>

<form method="POST" action="{{ route('hr.attendance.store') }}" class="card" x-data x-ref="sheet">
    @csrf
    <input type="hidden" name="day" value="{{ $day->toDateString() }}">
    <div class="card-header flex-wrap gap-2">
        <h2 class="font-semibold">Daily sheet</h2>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="$refs.sheet.querySelectorAll('[data-status]').forEach(s => { if (! s.value && ! s.dataset.away) s.value = 'Present' })">Mark the rest present</button>
    </div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Employee</th><th>Status</th><th>In</th><th>Out</th><th>Note</th><th>{{ $day->format('F') }} so far</th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    @php $entry = $entries->get($employee->id); $sum = $month->get($employee->id); $leave = $away->get($employee->id); @endphp
                    <tr>
                        <td><x-person :of="$employee" :sub="$employee->designation" /></td>
                        <td class="min-w-40"><x-form.select name="staff[{{ $employee->id }}][status]" data-status :data-away="$leave ? 1 : null" aria-label="Status of {{ $employee->full_name }}"><option value="">{{ $leave ? $leave->leave_type.' leave' : 'Not recorded' }}</option>@foreach(\App\Models\StaffAttendance::STATUSES as $status)<option @selected($entry?->status === $status)>{{ $status }}</option>@endforeach</x-form.select></td>
                        <td class="min-w-32"><x-form.input type="time" name="staff[{{ $employee->id }}][time_in]" value="{{ substr((string) $entry?->time_in, 0, 5) }}" aria-label="Arrival of {{ $employee->full_name }}" /></td>
                        <td class="min-w-32"><x-form.input type="time" name="staff[{{ $employee->id }}][time_out]" value="{{ substr((string) $entry?->time_out, 0, 5) }}" aria-label="Departure of {{ $employee->full_name }}" /></td>
                        <td class="min-w-48"><x-form.input name="staff[{{ $employee->id }}][note]" value="{{ $entry?->note }}" maxlength="255" aria-label="Note on {{ $employee->full_name }}" /></td>
                        <td class="text-sm text-gray-600">{{ collect(\App\Models\StaffAttendance::STATUSES)->map(fn ($status) => ($sum[$status] ?? 0).' '.strtolower($status))->implode(', ') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="ph-users-three" title="No employees yet" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($employees->isNotEmpty())
        <div class="p-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100">
            <p class="text-sm text-gray-600">Payroll cuts a day's pay only for days marked absent. Days left empty change nothing. Hours beyond the ordinary ones become overtime only when you agree to them in <a class="underline" href="{{ route('payroll.extras.attendance', ['month' => $day->format('Y-m')]) }}">Payroll</a>.</p>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save sheet</button>
        </div>
    @endif
</form>
@endsection
