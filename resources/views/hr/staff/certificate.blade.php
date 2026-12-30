@extends('layouts.app')

@section('title', 'Certificate of service, '.$employee->full_name.' - FedhaDesk')

@section('content')
<x-page-head title="Certificate of service" subtitle="Given to every employee who leaves" :backUrl="route('hr.staff.show', $employee)" />
<article class="invoice max-w-3xl mx-auto">
    @include('partials.paper-head', ['title' => 'Certificate of service', 'number' => $employee->emp_no, 'pdf' => request()->fullUrlWithQuery(['view' => 'pdf'])])
    <p class="text-sm px-5 sm:px-7 pb-4">This is to certify that the person named below was employed by us as follows.</p>
    <dl class="divide-y divide-gray-200 border-y border-gray-200 mx-5 sm:mx-7">
        @foreach($rows as $label => $value)<div class="grid sm:grid-cols-[14rem_1fr] gap-1 sm:gap-4 py-2.5"><dt>{{ $label }}</dt><dd>{!! filled($value) ? $value : '<span class="text-red-700">Not filled in</span>' !!}</dd></div>@endforeach
    </dl>
    @include('insurer._signatures', ['signers' => ['For the employer']])
</article>
@endsection
