@extends('layouts.app')

@section('title', 'My work - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

@if(! $employee)
    <x-page-head title="My work" />
    <section class="card"><x-empty icon="ph-user-circle" title="Your login is not linked to an employee" subtitle="Open your staff file, press Edit and choose your login under Employment." /></section>
@else
<x-page-head title="My work" :subtitle="e(implode(', ', array_filter([$employee->full_name, $employee->designation, $employee->branch?->name])))">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('myAdvance')"><i class="ph ph-hand-deposit"></i> Ask for an advance</button>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('myLeave')"><i class="ph ph-calendar-plus"></i> Ask for leave</button>
        @if($today?->status !== 'Absent' && ! $today?->time_out)
            <form method="POST" action="{{ route('hr.me.clock') }}">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-clock"></i> {{ $today ? 'I am leaving' : 'I have arrived' }}</button></form>
        @endif
    </x-slot:actions>
</x-page-head>

@if($today)
    <p class="card px-5 py-3 mb-4 text-sm"><strong>Today:</strong> {{ $today->status }}{{ $today->time_in ? ', in at '.substr($today->time_in, 0, 5) : '' }}{{ $today->time_out ? ', out at '.substr($today->time_out, 0, 5) : '' }}</p>
@endif

@include('hr._balances')

<div class="grid lg:grid-cols-2 gap-4 mt-4 items-start">
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">My leave</h2></div>@include('hr._leave_table', ['leaves' => $employee->leaves->sortByDesc('leave_from')])</section>
    <section class="card min-w-0">
        <div class="card-header"><h2 class="font-semibold">My payslips</h2></div>
        <div class="divide-y divide-gray-100">
            @forelse($salaries as $salary)
                <a href="{{ route('hr.me.payslip', $salary) }}" data-look="pdf" data-look-url="{{ route('hr.me.payslip', [$salary, 'view' => 'pdf']) }}" data-look-name="Payslip {{ $salary->payroll_month }}" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-gray-50"><span class="font-medium">{{ \Carbon\Carbon::createFromFormat('!Y-m', $salary->payroll_month)->format('F Y') }}</span><span class="tabular-nums font-semibold">TZS {{ number_format($salary->net_pay) }}</span></a>
            @empty
                <p class="px-5 py-8 text-sm text-gray-600 text-center">No payslips yet.</p>
            @endforelse
        </div>
    </section>
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">My advances</h2></div>@include('hr._advance_table', ['advances' => $employee->advances])</section>
    @include('partials.documents', ['kind' => 'staff', 'owner' => $employee, 'types' => [], 'canAdd' => false, 'canDelete' => false])
</div>

<x-modal id="myLeave" icon="ph-calendar-plus" title="Ask for leave" size="lg">
    <form method="POST" action="{{ route('hr.me.leave') }}" class="space-y-4">
        @csrf
        @include('hr._leave_fields', ['prefix' => 'ml'])
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('myLeave')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Send request</button></div>
    </form>
</x-modal>
<x-modal id="myAdvance" icon="ph-hand-deposit" title="Ask for an advance" size="lg">
    <form method="POST" action="{{ route('hr.me.advance') }}" class="space-y-4">
        @csrf
        @include('hr._advance_fields', ['prefix' => 'ma', 'agreement' => 'I agree that this is taken from my salary each month until it is repaid.'])
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('myAdvance')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Send request</button></div>
    </form>
</x-modal>
@endif
@endsection
