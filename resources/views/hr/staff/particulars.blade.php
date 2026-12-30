@extends('layouts.app')

@section('title', 'Particulars of employment, '.$employee->full_name.' - FedhaDesk')

@section('content')
<x-page-head title="Written particulars" subtitle="Give the employee a signed copy when work starts" :backUrl="route('hr.staff.show', $employee)">
    <x-slot:actions><a href="{{ route('hr.staff.edit', $employee) }}" class="kade-btn kade-btn-outline">Fill in details</a></x-slot:actions>
</x-page-head>
<article class="invoice max-w-3xl mx-auto">
    @include('partials.paper-head', ['title' => 'Particulars of employment', 'number' => $employee->emp_no, 'pdf' => request()->fullUrlWithQuery(['view' => 'pdf'])])
    <dl class="divide-y divide-gray-200 border-y border-gray-200 mx-5 sm:mx-7">
        @foreach($rows as $label => $value)<div class="grid sm:grid-cols-[14rem_1fr] gap-1 sm:gap-4 py-2.5"><dt>{{ $label }}</dt><dd>{!! filled($value) ? $value : '<span class="text-red-700">Not filled in</span>' !!}</dd></div>@endforeach
    </dl>
    @include('insurer._signatures', ['signers' => ['For the employer', 'Employee']])
</article>
@endsection
