@extends('layouts.app')

@section('title', 'Certificate of service, '.$employee->full_name.' - FedhaDesk')

@section('content')
<x-page-head title="Certificate of service" subtitle="Given to every employee who leaves" :backUrl="route('hr.staff.show', $employee)">
    <x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-primary no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions>
</x-page-head>

<div class="card print-area max-w-3xl mx-auto p-6 sm:p-10">
    <p class="text-xl font-semibold">{{ \App\Support\Tenant::institution()?->name ?? 'FedhaDesk' }}</p>
    <h2 class="text-base font-semibold mt-1 mb-6">Certificate of service</h2>
    <p class="text-sm mb-4">This is to certify that the person named below was employed by us as follows.</p>
    <dl class="divide-y divide-gray-200 border-y border-gray-200 text-sm">
        @foreach(['Name' => $employee->full_name, 'Employee number' => $employee->emp_no, 'Position' => $employee->designation, 'Department' => $employee->department, 'Place of work' => $employee->branch?->name,
            'Started' => $employee->joining_date?->format('d F Y'), 'Last working day' => $employee->exit_date->format('d F Y')] as $label => $value)
            @if(filled($value))<div class="grid sm:grid-cols-[14rem_1fr] gap-1 sm:gap-4 py-2.5"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>@endif
        @endforeach
    </dl>
    <div class="mt-14 text-sm max-w-xs"><div class="border-t border-gray-500 pt-2">For the employer</div><p class="text-gray-600 mt-1">Name, position, signature, stamp and date</p></div>
</div>
@endsection
