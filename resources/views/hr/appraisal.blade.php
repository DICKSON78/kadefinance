@extends('layouts.app')

@section('title', $appraisal->title.' - FedhaDesk')

@section('content')
@php $marks = \App\Models\StaffAppraisal::MARKS; $open = $appraisal->seen_at === null && $appraisal->employee->user_id !== auth()->id(); @endphp
@include('partials.module-tabs', ['module' => 'hr'])
<x-page-head :title="e($appraisal->title)" :subtitle="$appraisal->starts_on->format('d M Y').' to '.$appraisal->ends_on->format('d M Y')" :backUrl="auth()->user()->can('hr.manage') ? route('hr.appraisals') : route('hr.me')" />
<x-hero :of="$appraisal->employee" :title="$appraisal->employee->full_name" :over="$appraisal->employee->designation" :status="$appraisal->stage()" :tone="$appraisal->seen_at ? 'green' : 'amber'" :facts="[['ph-star', $appraisal->score ? $appraisal->score.' of 5' : null], ['ph-user', $appraisal->weighted('self') ? 'Own mark '.$appraisal->weighted('self') : null], ['ph-users-three', $appraisal->employee->department]]" />

<form method="POST" action="{{ route('hr.appraisals.review', $appraisal) }}" class="card">
    @csrf
    <div class="card-header"><h2 class="font-semibold">Goals</h2></div>
    <div class="overflow-x-auto"><table class="kade-table" data-plain>
        <thead><tr><th>Goal</th><th class="text-right">Weight</th><th>Own mark</th><th>Your mark</th></tr></thead>
        <tbody>@foreach($appraisal->goals as $at => $goal)
            <tr><td class="font-medium">{{ $goal['name'] }}</td><td class="text-right tabular-nums">{{ $goal['weight'] }}%</td>
                <td>{{ isset($goal['self']) ? $goal['self'].', '.$marks[$goal['self']] : 'Not yet' }}</td>
                <td>@if($open)<x-form.select name="marks[{{ $at }}]" aria-label="Mark for {{ $goal['name'] }}" required><option value="">Choose</option>@foreach($marks as $value => $label)<option value="{{ $value }}" @selected(old('marks.'.$at, $goal['mark'] ?? null) == $value)>{{ $value }}, {{ $label }}</option>@endforeach</x-form.select>@else{{ isset($goal['mark']) ? $goal['mark'].', '.$marks[$goal['mark']] : 'Not yet' }}@endif</td></tr>
        @endforeach</tbody>
    </table></div>
    <div class="p-5 space-y-4">
        @foreach(['What the employee wrote' => $appraisal->self_note, 'Answer of the employee' => $appraisal->answer] as $label => $text)@if($text)<div><p class="form-label">{{ $label }}</p><p class="text-sm whitespace-pre-line">{{ $text }}</p></div>@endif @endforeach
        @if($open)
            <x-field label="Your review" name="note" required hint="What went well, what has to change, and what was agreed"><x-form.textarea id="note" name="note" rows="4" maxlength="2000" required>{{ old('note', $appraisal->review_note) }}</x-form.textarea></x-field>
            <div class="flex justify-end"><button type="submit" class="kade-btn kade-btn-primary">Save the review</button></div>
        @elseif($appraisal->review_note)
            <div><p class="form-label">Review{{ $appraisal->reviewer ? ' of '.$appraisal->reviewer->name : '' }}</p><p class="text-sm whitespace-pre-line">{{ $appraisal->review_note }}</p></div>
        @endif
    </div>
</form>
@endsection
