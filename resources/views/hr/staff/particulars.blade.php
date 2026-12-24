@extends('layouts.app')

@section('title', 'Particulars, '.$employee->full_name.' - FedhaDesk')

@section('content')
@php
    $missing = '<span class="text-red-700">Not filled in</span>';
    $rows = [
        'Name' => e($employee->full_name), 'Age' => $employee->dob?->age ? $employee->dob->age.' years' : null, 'Sex' => e($employee->gender),
        'Permanent address' => e($employee->address), 'Place of recruitment' => e($employee->place_of_recruitment),
        'Job description' => nl2br(e(trim(($employee->designation ? $employee->designation."\n" : '').$employee->job_description))),
        'Date of commencement' => $employee->joining_date?->format('d F Y'),
        'Form and duration of the contract' => e(implode(', ', array_filter([$employee->employment_type, $employee->contract_ends_on ? 'until '.$employee->contract_ends_on->format('d F Y') : ($employee->employment_type === 'Permanent' ? 'no fixed end' : null)]))),
        'Place of work' => e($employee->branch?->name), 'Hours of work' => $employee->weekly_hours ? $employee->weekly_hours.' hours a week' : null,
        'Remuneration' => $employee->basic_salary > 0 ? 'TZS '.number_format($employee->basic_salary).' a month before tax' : null,
        'Benefits and allowances' => $allowances->map(fn ($item) => e($item->payhead->name).($item->amount > 0 ? ', TZS '.number_format($item->amount) : ''))->implode('<br>') ?: 'None',
        'Annual leave' => '28 consecutive days in each year of service',
    ];
@endphp
<x-page-head title="Written particulars" subtitle="Give the employee a signed copy when work starts" :backUrl="route('hr.staff.show', $employee)">
    <x-slot:actions><a href="{{ route('hr.staff.edit', $employee) }}" class="kade-btn kade-btn-outline no-print">Fill in details</a><button type="button" onclick="window.print()" class="kade-btn kade-btn-primary no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions>
</x-page-head>

<div class="card print-area max-w-3xl mx-auto p-6 sm:p-10">
    <p class="text-xl font-semibold">{{ \App\Support\Tenant::institution()?->name ?? 'FedhaDesk' }}</p>
    <h2 class="text-base font-semibold mt-1 mb-6">Statement of particulars of employment</h2>
    <dl class="divide-y divide-gray-200 border-y border-gray-200 text-sm">
        @foreach($rows as $label => $value)
            <div class="grid sm:grid-cols-[14rem_1fr] gap-1 sm:gap-4 py-2.5"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium">{!! filled($value) ? $value : $missing !!}</dd></div>
        @endforeach
    </dl>
    <div class="grid grid-cols-2 gap-10 mt-14 text-sm">
        @foreach(['For the employer', 'Employee'] as $party)
            <div><div class="border-t border-gray-500 pt-2">{{ $party }}</div><p class="text-gray-600 mt-1">Name, signature and date</p></div>
        @endforeach
    </div>
</div>
@endsection
