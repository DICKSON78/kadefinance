@extends('layouts.app')

@section('title', 'Leave - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

<x-page-head title="Leave" subtitle="Requests and the days each employee has left">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('leaveForm')"><i class="ph ph-plus"></i> Record leave</button></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Waiting" :value="number_format($counts['Pending'] ?? 0)" :href="route('hr.leaves', ['status' => 'Pending'])" hint2="Asked, not answered" />
    <x-stat-card icon="ph-calendar-minus" label="On leave today" :value="number_format($away)" :hint2="today()->format('d M Y')" />
    <x-stat-card icon="ph-check-circle" label="Approved" :value="number_format($counts['Approved'] ?? 0)" :href="route('hr.leaves', ['status' => 'Approved'])" hint2="Since the start" />
    <x-stat-card icon="ph-x-circle" label="Rejected" :value="number_format($counts['Rejected'] ?? 0)" :href="route('hr.leaves', ['status' => 'Rejected'])" hint2="Since the start" />
</div>

<div class="flex gap-2 mb-4 overflow-x-auto pb-1">
    @foreach(['' => 'All', 'Pending' => 'Waiting', 'Approved' => 'Approved', 'Rejected' => 'Rejected'] as $value => $label)
        <a href="{{ route('hr.leaves', array_filter(['status' => $value])) }}" class="kade-chip {{ (string) $status === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
</div>

<section class="card mb-4">
    <x-list-tools :rows="$leaves" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th class="text-right">Days</th><th>Reason</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($leaves as $leave)
                    <tr>
                        <td><a href="{{ route('hr.staff.show', $leave->employee_id) }}#time" class="font-medium hover:underline" style="color:#4E5186;">{{ $leave->employee?->full_name }}</a></td>
                        <td>{{ $leave->leave_type }}</td>
                        <td>{{ $leave->leave_from->format('d M') }} to {{ $leave->leave_to->format('d M Y') }}</td>
                        <td class="text-right tabular-nums">{{ $leave->total_days }}</td>
                        <td class="!whitespace-normal min-w-40">{{ $leave->reason }}</td>
                        <td><span class="badge badge-{{ ['Pending' => 'amber', 'Approved' => 'green', 'Rejected' => 'red'][$leave->status] ?? 'gray' }}">{{ $leave->status }}</span>@if($leave->approver)<span class="block text-xs text-gray-600">{{ $leave->approver->name }}</span>@endif</td>
                        <td>@if($leave->status === 'Pending')<div class="flex justify-end gap-1.5">
                            <form method="POST" action="{{ route('hr.leaves.approve', $leave) }}" data-confirm="Approve {{ $leave->total_days }} days for {{ $leave->employee?->full_name }}?">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Approve</button></form>
                            <form method="POST" action="{{ route('hr.leaves.reject', $leave) }}" data-confirm="Reject this leave?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Reject</button></form>
                            <x-record-actions kind="leave" :record="$leave" />
                        </div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="ph-calendar-minus" title="No leave here" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($leaves->hasPages())<div class="p-4">{{ $leaves->links() }}</div>@endif
</section>

<section class="card">
    <div class="card-header"><h2 class="font-semibold">Days left</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Employee</th><th class="text-right">Annual</th><th class="text-right">Sick</th><th class="text-right">Compassionate</th><th>Annual cycle ends</th></tr></thead>
            <tbody>
                @foreach($employees as $employee)
                    @php $left = \App\Support\LeaveRules::balances($employee); @endphp
                    <tr><td class="font-medium">{{ $employee->full_name }}</td>@foreach(['Annual', 'Sick', 'Compassionate'] as $type)<td class="text-right tabular-nums">{{ $left[$type]['left'] }} of {{ $left[$type]['days'] }}</td>@endforeach<td>{{ $left['Annual']['ends']->format('d M Y') }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<x-modal id="leaveForm" icon="ph-calendar-plus" title="Record leave" size="lg">
    <form method="POST" action="{{ route('hr.leaves.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="l_employee">Employee <span class="req">*</span></label><x-form.select id="l_employee" name="employee_id" required><option value="">Choose</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>{{ $employee->full_name }}</option>@endforeach</x-form.select></div>
        @include('hr._leave_fields', ['prefix' => 'l', 'employee' => null])
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('leaveForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
    </form>
</x-modal>
@endsection
