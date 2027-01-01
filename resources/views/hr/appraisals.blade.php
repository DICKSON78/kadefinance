@extends('layouts.app')

@section('title', 'Appraisals - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])

<x-page-head title="Appraisals" subtitle="Goals of a period, marked by the employee first and then by the reviewer">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('openAppraisal')"><i class="ph ph-plus"></i> Open a period</button></x-slot:actions>
</x-page-head>

<x-stat-cards :cards="[
    ['ph-pencil-line', 'Wait for the employee', number_format($stages['Open'] ?? 0), 'Own marks not given yet'],
    ['ph-hourglass-medium', 'Wait for the review', number_format($stages['Waits for the review'] ?? 0), 'The employee has finished'],
    ['ph-check-circle', 'Finished', number_format($stages['Finished'] ?? 0), number_format($stages['Waits for the employee'] ?? 0).' still to be read'],
    ['ph-star', 'Average mark', $average ? number_format($average, 2).' of 5' : '—', $period ?: 'All periods'],
]" />

@if($periods->count() > 1)
<div class="flex gap-2 mb-4 overflow-x-auto pb-1">
    <a href="{{ route('hr.appraisals') }}" class="kade-chip {{ $period ? '' : 'active' }}">All</a>
    @foreach($periods as $name)<a href="{{ route('hr.appraisals', ['period' => $name]) }}" class="kade-chip {{ $period === $name ? 'active' : '' }}">{{ $name }}</a>@endforeach
</div>
@endif

<section class="card">
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Employee</th><th>Period</th><th>Reviewer</th><th class="text-right">Own mark</th><th class="text-right">Mark</th><th>Stage</th><th></th></tr></thead>
        <tbody>@forelse($appraisals as $one)
            <tr>
                <td><x-person :of="$one->employee" :href="route('hr.staff.show', $one->employee_id).'#records'" :sub="$one->employee?->designation" /></td>
                <td>{{ $one->title }}<span class="block text-xs text-gray-600">{{ $one->starts_on->format('d M Y') }} to {{ $one->ends_on->format('d M Y') }}</span></td>
                <td>{{ $one->reviewer?->name ?? 'Anyone in HR' }}</td>
                <td class="text-right tabular-nums">{{ $one->weighted('self') ?? '' }}</td>
                <td class="text-right tabular-nums font-semibold">{{ $one->score ?? '' }}</td>
                <td><span class="badge badge-{{ ['Open' => 'gray', 'Waits for the review' => 'amber', 'Waits for the employee' => 'blue', 'Finished' => 'green'][$one->stage()] }}">{{ $one->stage() }}</span></td>
                <td><div class="flex justify-end gap-1.5"><a href="{{ route('hr.appraisals.show', $one) }}" class="kade-btn {{ $one->reviewed_at ? 'kade-btn-outline' : 'kade-btn-primary' }} kade-btn-xs">{{ $one->reviewed_at ? 'Open' : 'Review' }}</a><x-record-actions kind="appraisal" :record="$one" :edit="false" /></div></td>
            </tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-chart-line-up" title="No appraisals yet" subtitle="Open a period, for example January to June, and give its goals." /></td></tr>@endforelse</tbody>
    </table></div>
</section>

<x-modal id="openAppraisal" icon="ph-chart-line-up" title="Open a period" subtitle="Everybody chosen gets the same goals" size="lg">
    <form method="POST" action="{{ route('hr.appraisals.store') }}" class="space-y-4" x-data="{ goals: @js(array_values(old('goals', [['name' => 'Quality of the work', 'weight' => 40], ['name' => 'Work finished on time', 'weight' => 30], ['name' => 'Service to clients and colleagues', 'weight' => 30]]))), get sum() { return this.goals.reduce((all, one) => all + Number(one.weight || 0), 0) } }">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2"><x-field label="Name of the period" name="ap_title" required><x-form.input id="ap_title" name="title" maxlength="120" value="{{ old('title', 'January to June '.today()->year) }}" required /></x-field></div>
            <x-field label="First day" name="ap_from" required><x-form.input type="date" id="ap_from" name="starts_on" value="{{ old('starts_on', today()->startOfYear()->toDateString()) }}" required /></x-field>
            <x-field label="Last day" name="ap_to" required><x-form.input type="date" id="ap_to" name="ends_on" value="{{ old('ends_on', today()->startOfYear()->addMonths(6)->subDay()->toDateString()) }}" required /></x-field>
            <x-field label="Reviewer" name="ap_who" hint="Leave empty for anyone in HR"><x-form.select id="ap_who" name="reviewer_id"><option value="">Anyone in HR</option>@foreach($reviewers as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Employees" name="ap_staff" hint="Choose nobody to open it for everybody"><div id="ap_staff" class="max-h-36 overflow-y-auto rounded-lg border border-[#D0D5E3] p-2 space-y-1">@foreach($employees as $employee)<label class="flex items-center gap-2 px-1 py-0.5 text-sm"><input type="checkbox" name="employees[]" value="{{ $employee->id }}" @checked(in_array($employee->id, old('employees', [])))> {{ $employee->full_name }}</label>@endforeach</div></x-field>
        </div>
        <div class="space-y-2">
            <div class="flex items-center justify-between"><p class="form-label !mb-0">Goals and their weight</p><span class="badge" :class="sum === 100 ? 'badge-green' : 'badge-red'" x-text="sum + ' of 100'"></span></div>
            <template x-for="(goal, at) in goals" :key="at">
                <div class="flex items-center gap-2">
                    <x-form.input ::name="`goals[${at}][name]`" x-model="goal.name" maxlength="255" aria-label="Goal" required class="flex-1" />
                    <x-form.input type="number" ::name="`goals[${at}][weight]`" x-model="goal.weight" min="1" max="100" aria-label="Weight" required class="!w-24" />
                    <button type="button" class="kade-icon-btn kade-icon-btn-red" aria-label="Remove" @click="goals.splice(at, 1)" x-show="goals.length > 1"><i class="ph ph-trash"></i></button>
                </div>
            </template>
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="goals.push({ name: '', weight: '' })" x-show="goals.length < 12"><i class="ph ph-plus"></i> Add a goal</button>
        </div>
        @include('insurer._buttons', ['modal' => 'openAppraisal', 'label' => 'Open'])
    </form>
</x-modal>
@endsection
