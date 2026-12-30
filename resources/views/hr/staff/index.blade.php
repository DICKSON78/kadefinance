@extends('layouts.app')

@section('title', 'Staff - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

<x-page-head title="Staff" subtitle="Everyone who works in the office">
    <x-slot:actions><a href="{{ route('hr.staff.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add employee</a></x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<section class="card">
    <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto_auto] gap-3 border-b border-gray-100">
        <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Name, number, phone or position" aria-label="Search" />
        <x-form.select name="department" aria-label="Department"><option value="">All departments</option>@foreach($departments as $department)<option @selected(request('department') === $department)>{{ $department }}</option>@endforeach</x-form.select>
        <x-form.select name="status" aria-label="Status">@foreach(['Active' => 'Working', 'Inactive' => 'Left', 'all' => 'Everyone'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</x-form.select>
        <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
    </form>
    <x-list-tools :rows="$employees" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Employee</th><th>Position</th><th>Department</th><th>Branch</th><th>Phone</th><th>Contract</th><th class="text-right">Basic salary</th><th></th></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <td><a href="{{ route('hr.staff.show', $employee) }}" class="font-medium hover:underline" style="color:#4E5186;">{{ $employee->full_name }}</a> @if($employee->status !== 'Active')<span class="badge badge-gray">Left</span>@endif<span class="block text-xs text-gray-600">{{ $employee->emp_no }}</span></td>
                        <td>{{ $employee->designation }}</td>
                        <td>{{ $employee->department }}</td>
                        <td>{{ $employee->branch?->name }}</td>
                        <td>{{ $employee->phone }}</td>
                        <td>{{ $employee->employment_type }}@if($employee->contract_ends_on)<span class="block text-xs text-gray-600">Ends {{ $employee->contract_ends_on->format('d M Y') }}</span>@endif</td>
                        <td class="text-right tabular-nums">{{ number_format($employee->basic_salary) }}</td>
                        <td><div class="flex justify-end gap-1.5">
                            <a href="{{ route('hr.staff.show', $employee) }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="View {{ $employee->full_name }}"><i class="ph ph-eye"></i></a>
                            <a href="{{ route('hr.staff.edit', $employee) }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $employee->full_name }}"><i class="ph ph-pencil-simple"></i></a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="ph-users-three" title="No employees found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($employees->hasPages())<div class="p-4">{{ $employees->links() }}</div>@endif
</section>
@endsection
