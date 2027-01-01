@extends('layouts.app')

@section('title', $employee->full_name.' - FedhaDesk')

@section('content')
@php
    $tabs = [
        'details' => ['Details', 'ph-identification-card'], 'pay' => ['Pay', 'ph-money'], 'time' => ['Leave and attendance', 'ph-calendar-check'],
        'advances' => ['Advances', 'ph-hand-deposit'], 'documents' => ['Documents', 'ph-folder-open'], 'records' => ['Records', 'ph-notebook'],
    ];
    $tone = ['Pending' => 'amber', 'Approved' => 'green', 'Active' => 'blue', 'Repaid' => 'green', 'Rejected' => 'red', 'Draft' => 'gray', 'Paid' => 'green', 'Cancelled' => 'gray', 'Present' => 'green', 'Late' => 'amber', 'Absent' => 'red'];
    $dash = fn ($value) => filled($value) ? e($value) : '—';
    $date = fn ($value) => $value?->format('d M Y') ?? '—';
@endphp
<div x-data="{ tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'details', show(name) { this.tab = name; history.replaceState(null, '', '#' + name); } }">
    <x-page-head :title="e($employee->full_name)" :subtitle="e(implode(', ', array_filter([$employee->emp_no, $employee->designation, $employee->department])))" :backUrl="route('hr.staff.index')">
        <x-slot:actions>
            <a href="{{ route('hr.staff.particulars', $employee) }}" data-look="pdf" data-look-url="{{ route('hr.staff.particulars', [$employee, 'view' => 'pdf']) }}" data-look-name="Particulars of employment, {{ $employee->full_name }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Particulars</a>
            @if($employee->exit_date)<a href="{{ route('hr.staff.certificate', $employee) }}" data-look="pdf" data-look-url="{{ route('hr.staff.certificate', [$employee, 'view' => 'pdf']) }}" data-look-name="Certificate of service, {{ $employee->full_name }}" class="kade-btn kade-btn-outline"><i class="ph ph-certificate"></i> Certificate</a>@endif
            @if($employee->status !== 'Active' || $employee->exit_date)
                <form method="POST" action="{{ route('hr.staff.back', $employee) }}" data-confirm="Bring {{ $employee->full_name }} back to work? Final dues not paid yet are removed.">@csrf<button type="submit" class="kade-btn kade-btn-outline">{{ $employee->status === 'Active' ? 'Cancel leaving' : 'Bring back' }}</button></form>
            @else
                <a href="{{ route('hr.staff.leaving', $employee) }}" class="kade-btn kade-btn-outline"><i class="ph ph-sign-out"></i> Leaves work</a>
            @endif
            <a href="{{ route('hr.staff.edit', $employee) }}" class="kade-btn kade-btn-primary"><i class="ph ph-pencil-simple"></i> Edit</a>
        </x-slot:actions>
    </x-page-head>
    <x-hero :of="$employee" :title="$employee->full_name" :over="$employee->designation" :status="$employee->status === 'Active' ? 'Working' : 'Left'" :tone="$employee->status === 'Active' ? 'green' : 'gray'" :facts="[['ph-hash', $employee->emp_no], ['ph-phone', $employee->phone], ['ph-envelope-simple', $employee->email], ['ph-users-three', $employee->department]]" />

    @if($missing && $employee->status === 'Active')
        <p class="card px-5 py-3 mb-4 text-sm flex flex-wrap items-center gap-2"><i class="ph ph-folder-dashed text-lg" style="color:#B45F3A"></i><strong>Still missing on this file:</strong> @foreach($missing as $one)<span class="badge badge-amber">{{ $one }}</span>@endforeach</p>
    @endif
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1" role="tablist" aria-label="Employee sections">
        @foreach($tabs as $key => [$label, $icon])
            <button type="button" role="tab" class="kade-chip shrink-0 !px-4 !py-2 !text-sm" :class="tab === '{{ $key }}' && 'active'" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>
        @endforeach
    </div>

    <div x-show="tab === 'details'" class="grid lg:grid-cols-2 gap-4 items-start">
        <x-section icon="ph-user" title="Personal details">
            <x-show-row icon="ph-phone" tone="green" label="Phone" :value="$dash($employee->phone)" />
            <x-show-row icon="ph-envelope-simple" tone="blue" label="Email" :value="$dash($employee->email)" />
            <x-show-row icon="ph-map-pin" tone="brand" label="Permanent address" :value="$dash($employee->address)" />
            <x-show-row icon="ph-cake" tone="purple" label="Born" :value="$employee->dob ? $date($employee->dob).', '.$employee->dob->age.' years' : '—'" />
            <x-show-row icon="ph-gender-intersex" tone="gold" label="Gender and marital status" :value="$dash(implode(', ', array_filter([$employee->gender, $employee->marital_status])))" />
            <x-show-row icon="ph-identification-card" tone="amber" label="ID" :value="$dash(implode(' ', array_filter([$employee->id_type, $employee->id_number])))" />
            <x-show-row icon="ph-first-aid" tone="red" label="Emergency contact" :value="$dash(implode(', ', array_filter([$employee->emergency_name, $employee->emergency_relationship, $employee->emergency_phone])))" />
        </x-section>
        <div class="space-y-4">
            <x-section icon="ph-briefcase" title="Employment">
                <x-show-row icon="ph-buildings" tone="blue" label="Branch" :value="$dash($employee->branch?->name)" />
                <x-show-row icon="ph-file-text" tone="gold" label="Contract" :value="$dash($employee->employment_type)" />
                <x-show-row icon="ph-calendar-check" tone="green" label="Started" :value="$date($employee->joining_date)" />
                <x-show-row icon="ph-hourglass-medium" tone="amber" label="Probation ends" :value="$date($employee->probation_ends_on)" />
                <x-show-row icon="ph-flag-checkered" tone="red" label="Contract ends" :value="$date($employee->contract_ends_on)" />
                <x-show-row icon="ph-sign-in" tone="purple" label="System login" :value="$dash($employee->user?->name)" />
                @if($employee->exit_date)<x-show-row icon="ph-sign-out" tone="gray" label="Last working day" :value="$date($employee->exit_date).(($why = implode(': ', array_filter([$employee->exit_kind, $employee->exit_reason]))) ? ', '.e($why) : '')" />@endif
            </x-section>
            <x-section icon="ph-desktop-tower" title="Office property held">
                @forelse($employee->assets as $asset)
                    <p class="text-sm py-1.5"><span class="font-medium">{{ $asset->name }}</span> <span class="text-gray-600">{{ $asset->asset_no }}{{ $asset->serial_no ? ', '.$asset->serial_no : '' }}</span></p>
                @empty
                    <p class="text-sm text-gray-600">None.</p>
                @endforelse
            </x-section>
        </div>
    </div>

    <div x-show="tab === 'pay'" x-cloak class="grid lg:grid-cols-3 gap-4 items-start">
        <x-section icon="ph-bank" title="Pay details">
            <x-show-row icon="ph-money" tone="green" label="Basic salary" :value="'TZS '.number_format($employee->basic_salary)">@if($least !== null && $employee->basic_salary < $least)<span class="badge badge-red mt-1">Below the lowest pay, TZS {{ number_format($least) }}</span>@endif</x-show-row>
            <x-show-row icon="ph-bank" tone="blue" label="Paid to" :value="$dash($employee->payPlace())" />
            <x-show-row icon="ph-shield-check" tone="gold" label="NSSF or pension number" :value="$dash($employee->nssf_no)" />
            <x-show-row icon="ph-receipt" tone="red" label="TIN" :value="$dash($employee->tin)" />
            @if(! $employee->is_resident || $employee->is_secondary)<x-show-row icon="ph-percent" tone="amber" label="Tax" :value="$employee->is_resident ? 'Second job, 30% on all pay' : 'Does not live in Tanzania, 15% on all pay'" />@endif
            @foreach($payheads->groupBy(fn ($item) => $item->payhead->side()) as $side => $items)
                <p class="pt-5 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $side }}</p>
                <dl class="text-sm divide-y divide-gray-100">@foreach($items as $item)<div class="flex justify-between gap-4 py-2.5"><dt class="text-gray-700">{{ $item->payhead->plainName() }}</dt><dd class="font-medium text-right">{{ $item->says() }}</dd></div>@endforeach</dl>
            @endforeach
            <div class="grid gap-2 pt-4">
                <button type="button" class="kade-btn kade-btn-primary justify-center" onclick="openModal('newPay')"><i class="ph ph-trend-up"></i> Change the salary</button>
                <button type="button" class="kade-btn kade-btn-outline justify-center" onclick="openModal('newPlace')"><i class="ph ph-bank"></i> Change where it is paid</button>
                @can('payroll.manage')<a href="{{ route('payroll.pay_structure', $employee) }}" class="kade-btn kade-btn-outline justify-center"><i class="ph ph-list-plus"></i> Allowances and deductions</a>@endcan
            </div>
        </x-section>
        <div class="lg:col-span-2 min-w-0 space-y-4">
        @include('hr.staff._pay')
        @include('payroll._loans')
        <section class="card min-w-0">
            <div class="card-header"><h2 class="font-semibold">Salaries</h2>@can('payroll.manage')<span class="flex flex-wrap gap-2">@foreach($years as $year)<a href="{{ route('payroll.year', [$employee, $year]) }}" data-look="pdf" data-look-url="{{ route('payroll.year', [$employee, $year]) }}" data-look-name="Pay and tax of {{ $year }}, {{ $employee->full_name }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-pdf"></i> {{ $year }}</a>@endforeach</span>@endcan</div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
                <thead><tr><th>Month</th><th class="text-right">Gross</th><th class="text-right">Deductions</th><th class="text-right">Net</th><th>Status</th><th></th></tr></thead>
                <tbody>@forelse($salaries as $salary)
                    <tr><td class="font-medium">{{ $salary->payroll_month }}</td><td class="text-right tabular-nums">{{ number_format($salary->gross_pay) }}</td><td class="text-right tabular-nums">{{ number_format($salary->total_deductions) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($salary->net_pay) }}</td><td><span class="badge badge-{{ $tone[$salary->status] ?? 'gray' }}">{{ $salary->status }}</span></td>
                        <td class="text-right">@can('payroll.manage')<a href="{{ route('payroll.payslip', $salary) }}" data-look="pdf" data-look-url="{{ route('payroll.payslip', [$salary, 'view' => 'pdf']) }}" data-look-language="{{ $slipLanguage }}" data-look-name="Payslip, {{ $employee->full_name }}, {{ $salary->payroll_month }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="Payslip {{ $salary->payroll_month }}"><i class="ph ph-eye"></i></a>@endcan</td></tr>
                @empty<tr><td colspan="6" class="text-center py-8 text-gray-600">No salary yet.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
        </div>
    </div>

    <div x-show="tab === 'time'" x-cloak class="space-y-4">
        @include('hr._balances')
        <div class="grid lg:grid-cols-2 gap-4 items-start">
            <section class="card min-w-0">
                <div class="card-header"><h2 class="font-semibold">Leave</h2><a href="{{ route('hr.leaves') }}" class="kade-btn kade-btn-outline kade-btn-sm">Leave page</a></div>
                @include('hr._leave_table', ['leaves' => $employee->leaves])
            </section>
            <section class="card min-w-0">
                <div class="card-header"><h2 class="font-semibold">Attendance, last 31 entries</h2></div>
                <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
                    <thead><tr><th>Day</th><th>In</th><th>Out</th><th>Status</th><th>Note</th></tr></thead>
                    <tbody>@forelse($attendance as $entry)
                        <tr><td>{{ $entry->day->format('D d M Y') }}</td><td>{{ substr((string) $entry->time_in, 0, 5) }}</td><td>{{ substr((string) $entry->time_out, 0, 5) }}</td><td><span class="badge badge-{{ $tone[$entry->status] ?? 'gray' }}">{{ $entry->status }}</span></td><td>{{ $entry->note }}</td></tr>
                    @empty<tr><td colspan="5" class="text-center py-8 text-gray-600">Nothing recorded.</td></tr>@endforelse</tbody>
                </table></div>
            </section>
        </div>
    </div>

    <div x-show="tab === 'advances'" x-cloak>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Salary advances</h2><a href="{{ route('hr.advances') }}" class="kade-btn kade-btn-outline kade-btn-sm">Advances page</a></div>
            @include('hr._advance_table', ['advances' => $employee->advances])
        </section>
    </div>

    <div x-show="tab === 'documents'" x-cloak>
        @include('partials.documents', ['kind' => 'staff', 'owner' => $employee, 'types' => \App\Models\Document::STAFF_TYPES, 'canAdd' => true, 'canDelete' => true])
    </div>

    <div x-show="tab === 'records'" x-cloak class="space-y-4">
        @if($employee->appraisals->isNotEmpty())
        <x-section icon="ph-chart-line-up" title="Appraisals">
            <div class="divide-y divide-gray-100">@foreach($employee->appraisals as $one)
                <a href="{{ route('hr.appraisals.show', $one) }}" class="flex items-center justify-between gap-3 py-3 text-sm hover:bg-gray-50"><span><span class="font-semibold">{{ $one->title }}</span><span class="block text-xs text-gray-600">{{ $one->stage() }}</span></span><span class="font-semibold tabular-nums">{{ $one->score ? $one->score.' of 5' : '' }}</span></a>
            @endforeach</div>
        </x-section>
        @endif
        <x-section icon="ph-notebook" title="Records" subtitle="Appraisals, training, promotions and warnings">
            <x-slot:actions><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('recordForm')"><i class="ph ph-plus"></i> Add record</button></x-slot:actions>
            <div class="divide-y divide-gray-100">
                @forelse($employee->records as $record)
                    <div class="py-3 text-sm">
                        <div class="flex flex-wrap items-center gap-2"><span class="badge {{ str_contains($record->type, 'warning') || $record->type === 'Hearing' ? 'badge-red' : 'badge-blue' }}">{{ $record->type }}</span><span class="font-semibold">{{ $record->title }}</span>@if($record->rating)<span class="text-gray-600">{{ $record->rating }} of 5</span>@endif<span class="ml-auto flex gap-1.5"><x-record-actions kind="staff-record" :record="$record" /></span></div>
                        @if($record->details)<p class="mt-1 whitespace-pre-line">{{ $record->details }}</p>@endif
                        <p class="mt-1 text-xs text-gray-600">{{ $record->happened_on->format('d M Y') }}{{ $record->author ? ', written by '.$record->author->name : '' }}</p>
                    </div>
                @empty
                    <x-empty icon="ph-notebook" title="No records yet" />
                @endforelse
            </div>
        </x-section>
    </div>
</div>

<x-modal id="recordForm" icon="ph-notebook" title="Add record" size="lg">
    <form method="POST" action="{{ route('hr.staff.records.store', $employee) }}" class="space-y-4">
        @csrf
        <div class="grid sm:grid-cols-3 gap-4">
            <div><label class="form-label" for="r_type">Type <span class="req">*</span></label><x-form.select id="r_type" name="type" required>@foreach(\App\Models\StaffRecord::TYPES as $type)<option>{{ $type }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="r_date">Date <span class="req">*</span></label><x-form.input type="date" id="r_date" name="happened_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
            <div><label class="form-label" for="r_rating">Rating</label><x-form.select id="r_rating" name="rating"><option value="">None</option>@foreach([5 => 'Excellent', 4 => 'Good', 3 => 'Meets the job', 2 => 'Below', 1 => 'Poor'] as $value => $label)<option value="{{ $value }}">{{ $value }}, {{ $label }}</option>@endforeach</x-form.select></div>
            <div class="sm:col-span-3"><label class="form-label" for="r_title">Title <span class="req">*</span></label><x-form.input id="r_title" name="title" maxlength="255" required /></div>
            <div class="sm:col-span-3"><label class="form-label" for="r_details">Details</label><x-form.textarea id="r_details" name="details" rows="4"></x-form.textarea></div>
        </div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('recordForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save record</button></div>
    </form>
</x-modal>
@include('hr.staff._pay_forms')
@endsection
