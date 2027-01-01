@php
    $parts = [
        'The Employee' => ['Name', 'Age', 'Sex', 'Permanent address', 'Place of recruitment'],
        'The work' => ['Job description', 'Date of commencement', 'Form and duration of the contract', 'Place of work', 'Hours of work'],
        'Pay and leave' => ['Remuneration', 'Benefits and allowances', 'Annual leave'],
    ];
    $left = collect($rows)->except(array_merge(...array_values($parts)))->keys()->all();
    $employer = $institution?->name ?? 'The Employer';
@endphp
<x-pdf.contract title="Particulars of employment" :number="$employee->emp_no" :institution="$institution" :initials="['Employee', 'Employer']">
<p class="made">These are the written particulars of the employment, given on <b>{{ now()->format('d F Y') }}</b></p>
<p class="mid">BETWEEN</p>
<table class="who"><tr><td class="n">(1)</td><td><b>{{ $employer }}</b>{{ $institution?->address ? ', of '.$institution->address : '' }} (“the Employer”);</td></tr></table>
<p class="mid">AND</p>
<table class="who"><tr><td class="n">(2)</td><td><b>{{ $employee->full_name }}</b> (“the Employee”).</td></tr></table>
@foreach(array_filter($parts + ['Other particulars' => $left]) as $part => $labels)
<h3>{{ $loop->iteration }}. &nbsp; {{ $part }}</h3>
<table class="terms">@foreach($labels as $label)<tr><td class="n">{{ $loop->parent->iteration }}.{{ $loop->iteration }}</td><td class="k">{{ $label }}</td><td>{!! filled($rows[$label] ?? null) ? $rows[$label] : '—' !!}</td></tr>@endforeach</table>
@endforeach
<div style="page-break-inside:avoid"><h3>Signatures</h3>
<x-pdf.sign-here as="the Employee" :name="$employee->full_name" :about="$employee->emp_no" />
<x-pdf.sign-here as="a person who may sign for the Employer" :name="$employer" :stamp="\App\Services\Stamp::onPaper($institution)" :asks="['Name', 'Position', 'Signature', 'Date']" /></div>
</x-pdf.contract>
