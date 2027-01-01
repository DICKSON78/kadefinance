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
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('myClaim')"><i class="ph ph-receipt"></i> I spent money</button>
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

@if($reviews->isNotEmpty())
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Reviews waiting for you</h2></div><div class="divide-y divide-gray-100">
    @foreach($reviews as $one)<a href="{{ route('hr.appraisals.show', $one) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50"><x-person :of="$one->employee" :sub="$one->title" /><span class="badge badge-{{ $one->self_at ? 'amber' : 'gray' }}">{{ $one->self_at ? 'Ready for you' : 'The employee has not finished' }}</span></a>@endforeach
</div></section>
@endif
@include('hr._balances')

<div class="grid lg:grid-cols-2 gap-4 mt-4 items-start">
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">My leave</h2></div>@include('hr._leave_table', ['leaves' => $employee->leaves->sortByDesc('leave_from')])</section>
    <section class="card min-w-0">
        <div class="card-header"><h2 class="font-semibold">My payslips</h2><span class="flex flex-wrap gap-2">@foreach($years as $year)<a href="{{ route('hr.me.year', $year) }}" data-look="pdf" data-look-url="{{ route('hr.me.year', $year) }}" data-look-name="My pay and tax of {{ $year }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-pdf"></i> {{ $year }}</a>@endforeach</span></div>
        <div class="divide-y divide-gray-100">
            @forelse($salaries as $salary)
                <a href="{{ route('hr.me.payslip', $salary) }}" data-look="pdf" data-look-url="{{ route('hr.me.payslip', [$salary, 'view' => 'pdf']) }}" data-look-language="{{ $slipLanguage }}" data-look-name="Payslip {{ $salary->payroll_month }}" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-gray-50"><span class="font-medium">{{ \Carbon\Carbon::createFromFormat('!Y-m', $salary->payroll_month)->format('F Y') }}</span><span class="tabular-nums font-semibold">TZS {{ number_format($salary->net_pay) }}</span></a>
            @empty
                <p class="px-5 py-8 text-sm text-gray-600 text-center">No payslips yet.</p>
            @endforelse
        </div>
    </section>
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">My advances</h2></div>@include('hr._advance_table', ['advances' => $employee->advances])</section>
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">Money I spent for the office</h2></div>
        <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>What for</th><th class="text-right">Amount</th><th>Receipt</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($employee->claims->sortByDesc('id') as $claim)<tr><td>{{ $claim->description }}<span class="block text-xs text-gray-600">{{ $claim->spent_on->format('d M Y') }}</span></td><td class="text-right tabular-nums font-semibold">{{ number_format($claim->amount) }}</td><td>@include('hr._receipt')</td><td>@include('hr._claim_status')</td><td><div class="flex justify-end gap-1.5"><x-record-actions kind="staff-claim" :record="$claim" /></div></td></tr>
            @empty<tr><td colspan="5" class="text-center py-8 text-gray-600">Nothing yet.</td></tr>@endforelse</tbody></table></div>
    </section>
    <section class="card min-w-0" id="appraisals"><div class="card-header"><h2 class="font-semibold">My appraisals</h2></div><div class="divide-y divide-gray-100">
        @forelse($employee->appraisals as $one)
            <div class="flex items-center justify-between gap-3 px-5 py-3 text-sm"><span><span class="font-medium">{{ $one->title }}</span><span class="block text-xs text-gray-600">{{ $one->stage() === 'Open' ? 'Mark your own work' : $one->stage() }}{{ $one->score ? ', '.$one->score.' of 5' : '' }}</span></span>
                <button type="button" class="kade-btn {{ in_array($one->stage(), ['Open', 'Waits for the employee'], true) ? 'kade-btn-primary' : 'kade-btn-outline' }} kade-btn-sm" onclick="openModal('appraisal{{ $one->id }}')">{{ ['Open' => 'Mark', 'Waits for the employee' => 'Read'][$one->stage()] ?? 'Look' }}</button></div>
        @empty<p class="px-5 py-8 text-sm text-gray-600 text-center">None yet.</p>@endforelse
    </div></section>
    @include('partials.documents', ['kind' => 'staff', 'owner' => $employee, 'types' => [], 'canAdd' => false, 'canDelete' => false])
</div>

@foreach($employee->appraisals as $one)
@php $marks = \App\Models\StaffAppraisal::MARKS; $mine = $one->reviewed_at === null; @endphp
<x-modal :id="'appraisal'.$one->id" icon="ph-chart-line-up" :title="$one->title" :subtitle="$one->starts_on->format('d M Y').' to '.$one->ends_on->format('d M Y')" size="lg">
    <form method="POST" action="{{ route('hr.me.appraisal', $one) }}" class="space-y-4">@csrf
        <div class="space-y-3">@foreach($one->goals as $at => $goal)
            <div class="flex flex-wrap items-center justify-between gap-3"><span class="text-sm font-medium flex-1 min-w-40">{{ $goal['name'] }} <span class="font-normal text-gray-600">{{ $goal['weight'] }}%</span></span>
                @if($mine)<x-form.select name="marks[{{ $at }}]" class="!w-52" aria-label="Mark for {{ $goal['name'] }}" required><option value="">Choose</option>@foreach($marks as $value => $label)<option value="{{ $value }}" @selected(($goal['self'] ?? null) == $value)>{{ $value }}, {{ $label }}</option>@endforeach</x-form.select>
                @else<span class="text-sm text-gray-600">You: {{ $goal['self'] ?? '—' }} &nbsp; Reviewer: <strong class="text-gray-900">{{ $goal['mark'] ?? '—' }}</strong></span>@endif</div>
        @endforeach</div>
        @if($one->review_note)<div><p class="form-label">Review{{ $one->score ? ', '.$one->score.' of 5' : '' }}</p><p class="text-sm whitespace-pre-line">{{ $one->review_note }}</p></div>@endif
        @if($one->seen_at)
            @if($one->answer)<div><p class="form-label">Your answer</p><p class="text-sm whitespace-pre-line">{{ $one->answer }}</p></div>@endif
        @else
            <x-field :label="$mine ? 'What you want your reviewer to know' : 'Your answer'" :name="'an'.$one->id"><x-form.textarea :id="'an'.$one->id" name="note" rows="3" maxlength="2000">{{ $mine ? $one->self_note : '' }}</x-form.textarea></x-field>
            @include('insurer._buttons', ['modal' => 'appraisal'.$one->id, 'label' => $mine ? 'Send' : 'I have read it'])
        @endif
    </form>
</x-modal>
@endforeach
<x-modal id="myClaim" icon="ph-receipt" title="Money I spent for the office" size="lg">
    <form method="POST" action="{{ route('hr.me.claim') }}" enctype="multipart/form-data" class="space-y-4">@csrf
        @include('hr._claim_fields', ['prefix' => 'mc'])
        @include('insurer._buttons', ['modal' => 'myClaim', 'label' => 'Send'])
    </form>
</x-modal>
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
