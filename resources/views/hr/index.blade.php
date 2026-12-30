@extends('layouts.app')

@section('title', 'HR and staff - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

<x-page-head title="HR and staff" :subtitle="today()->format('l, d F Y')">
    <x-slot:actions>
        <a href="{{ route('hr.attendance') }}" class="kade-btn kade-btn-outline"><i class="ph ph-clock"></i> Attendance</a>
        <a href="{{ route('hr.staff.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add employee</a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Employees" :value="number_format($staff->count())" :href="route('hr.staff.index')" hint2="Working here now" />
    <x-stat-card icon="ph-user-check" label="Present today" :value="number_format($present)" :hint2="$absent ? $absent.' absent' : 'Nobody marked absent'" :href="route('hr.attendance')" />
    <x-stat-card icon="ph-calendar-minus" label="On leave today" :value="number_format($away->count())" :href="route('hr.leaves')" hint2="Their leave is approved" />
    <x-stat-card icon="ph-hourglass-medium" label="Waiting for you" :value="number_format($leaveRequests->count() + $advanceRequests->count())" hint2="Leave and advances" />
</div>

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Requests to decide</h2></div>
            <div class="divide-y divide-gray-100">
                @foreach($leaveRequests as $leave)
                    <a href="{{ route('hr.leaves', ['status' => 'Pending']) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="font-medium text-sm">{{ $leave->employee?->full_name }}</span><span class="block text-xs text-gray-600">{{ $leave->leave_type }} leave, {{ $leave->leave_from->format('d M') }} to {{ $leave->leave_to->format('d M Y') }}</span></span>
                        <span class="badge badge-amber">{{ $leave->total_days }} days</span>
                    </a>
                @endforeach
                @foreach($advanceRequests as $advance)
                    <a href="{{ route('hr.advances', ['status' => 'Pending']) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="font-medium text-sm">{{ $advance->employee?->full_name }}</span><span class="block text-xs text-gray-600">Salary advance over {{ $advance->months }} month(s)</span></span>
                        <span class="font-semibold text-sm tabular-nums">TZS {{ number_format($advance->amount) }}</span>
                    </a>
                @endforeach
                @if($leaveRequests->isEmpty() && $advanceRequests->isEmpty())
                    <x-empty icon="ph-check-circle" title="Nothing waiting" />
                @endif
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Contracts and probations ending within 60 days</h2></div>
            <div class="divide-y divide-gray-100">
                @forelse($ending as $item)
                    <a href="{{ route('hr.staff.show', $item['employee']) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="font-medium text-sm">{{ $item['employee']->full_name }}</span><span class="block text-xs text-gray-600">{{ $item['what'] }}, {{ $item['employee']->designation }}</span></span>
                        <span class="badge {{ $item['date']->isPast() && ! $item['date']->isToday() ? 'badge-red' : 'badge-amber' }}">{{ $item['date']->format('d M Y') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-6 text-sm text-gray-600">None.</p>
                @endforelse
            </div>
        </section>
    </div>
    <div class="space-y-4">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">On leave today</h2></div>
            <div class="divide-y divide-gray-100">
                @forelse($away as $leave)
                    <div class="px-5 py-3 text-sm"><span class="font-medium">{{ $leave->employee?->full_name }}</span><span class="block text-xs text-gray-600">{{ $leave->leave_type }}, back {{ $leave->leave_to->addDay()->format('d M') }}</span></div>
                @empty
                    <p class="px-5 py-6 text-sm text-gray-600">Nobody.</p>
                @endforelse
            </div>
        </section>
        @foreach(['By department' => $departments, 'By contract' => $types] as $title => $rows)
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $title }}</h2></div>
                <div class="card-body space-y-2 text-sm">
                    @forelse($rows as $label => $number)
                        <div class="flex justify-between gap-3"><span>{{ $label }}</span><span class="font-semibold tabular-nums">{{ $number }}</span></div>
                    @empty
                        <p class="text-gray-600">No employees yet.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</div>
@endsection
