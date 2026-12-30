@extends('layouts.app')

@section('title', 'Working days - FedhaDesk')

@section('content')
<x-page-head title="Working days" subtitle="No installment falls due on a day you do not work" />
<div class="grid lg:grid-cols-2 gap-4">
    <section class="card"><div class="card-header"><h2 class="font-semibold">The week</h2></div>
        <form method="POST" action="{{ route('working_days.update') }}" class="p-5 space-y-5">@csrf
            <fieldset><legend class="form-label">Days worked</legend><div class="flex flex-wrap gap-x-5 gap-y-3">@foreach(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $place => $day)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="days[]" value="{{ $place + 1 }}" class="rounded" @checked(in_array($place + 1, $settings['days'], true))> {{ $day }}</label>@endforeach</div></fieldset>
            <x-field label="An installment on another day is due" name="move"><x-form.select id="move" name="move">@foreach(\App\Services\WorkingDays::MOVES as $value => $label)<option value="{{ $value }}" @selected($settings['move'] === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
            <button type="submit" class="kade-btn kade-btn-primary">Save</button></form></section>
    <section class="card"><div class="card-header"><h2 class="font-semibold">Add a holiday</h2></div>
        <form method="POST" action="{{ route('working_days.holidays.store') }}" class="p-5 space-y-4">@csrf
            <x-field label="Name" name="name" required :error="$errors->first('name')"><x-form.input id="name" name="name" maxlength="255" value="{{ old('name') }}" required placeholder="e.g. Eid al-Fitr" /></x-field>
            <div class="grid sm:grid-cols-2 gap-4"><x-field label="From" name="starts_on" required :error="$errors->first('starts_on')"><x-form.input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on') }}" required /></x-field><x-field label="Until" name="ends_on" hint="Empty for one day" :error="$errors->first('ends_on')"><x-form.input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on') }}" /></x-field></div>
            @if($branches->count() > 1)<x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</x-form.select></x-field>@endif
            <p class="text-sm text-gray-600">Installments of running loans that fall on it move at once.</p><button type="submit" class="kade-btn kade-btn-primary">Add</button></form></section>
</div>
<section class="card mt-4"><div class="card-header"><h2 class="font-semibold">Holidays</h2></div><x-list-tools :rows="$holidays" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-calendar-x">Name</th><th>Days</th><th>Branch</th><th></th></tr></thead><tbody>
    @forelse($holidays as $holiday)<tr><td class="font-medium">{{ $holiday->name }}</td><td>{{ $holiday->starts_on->format('d M Y') }}{{ $holiday->ends_on->isSameDay($holiday->starts_on) ? '' : ' to '.$holiday->ends_on->format('d M Y') }}</td><td>{{ $holiday->branch?->name ?? 'All' }}</td><td class="text-right"><form method="POST" action="{{ route('working_days.holidays.destroy', $holiday) }}" data-confirm="Remove {{ $holiday->name }}?">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form></td></tr>
    @empty<tr><td colspan="4"><x-empty icon="ph-calendar-check" title="No holidays yet" /></td></tr>@endforelse</tbody></table></div>@if($holidays->hasPages())<div class="px-5 py-4">{{ $holidays->links() }}</div>@endif</section>
@endsection
