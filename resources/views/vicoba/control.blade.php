@extends('layouts.app')

@section('title', 'Internal control - FedhaDesk')

@section('content')
@php use App\Http\Controllers\VicobaControlController; use App\Services\VicobaControl; $bad = collect($figures)->where('isBad', true)->count(); $last = $reports->first(); @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Internal control" subtitle="One person looks through the books of the group and tells the members what was found (GN 678 of 2019, regulation 26)"><x-slot:actions>@include('vicoba._picker', ['one' => true])
    @if($group)@can('vicoba.decide')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('person')"><i class="ph ph-user-focus"></i> Who checks</button>@endcan
    @if($person && $person['education'])<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('check')"><i class="ph ph-list-checks"></i> New report</button>@endif @endif</x-slot:actions></x-page-head>
@if(! $group) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-detective" label="Who checks" :value="$person['name'] ?? 'Nobody yet'" :hint2="$person ? ($person['member'] ? 'A member without another post' : 'From outside the group') : 'The group chooses one at a meeting'" />
    <x-stat-card icon="ph-warning" label="Things to look at" :value="number_format($bad)" :hint2="'Since '.$from->format('d M Y')" />
    <x-stat-card icon="ph-file-text" label="Reports" :value="number_format($reports->count())" :hint2="$last ? 'The last up to '.$last->to_day->format('d M Y') : 'None written yet'" />
    <x-stat-card icon="ph-check-circle" label="Not settled" :value="number_format($reports->whereNull('settled_on')->filter(fn ($one) => in_array('bad', $one->checks, true))->count())" hint2="Something was found, and is still open" />
</div>
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_24rem] gap-4 items-start">
    <section class="card"><div class="card-header"><h2 class="font-semibold">Reports</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Report</th><th>Days</th><th>Checked by</th><th>Found</th><th>Read to the members</th><th></th></tr></thead><tbody>
        @forelse($reports as $report)@php $wrong = collect($report->checks)->filter(fn ($one) => $one === 'bad')->keys(); @endphp
            <tr><td class="font-semibold whitespace-nowrap">{{ $report->report_no }}</td><td class="whitespace-nowrap">{{ $report->from_day->format('d M') }} to {{ $report->to_day->format('d M Y') }}</td><td>{{ $report->controller_name }}</td>
                <td>@if($wrong->isEmpty())<span class="badge badge-green">In order</span>@else<span class="badge badge-{{ $report->settled_on ? 'gray' : 'red' }}">{{ $report->settled_on ? 'Settled '.$report->settled_on->format('d M Y') : $wrong->count().' not in order' }}</span><span class="block text-xs text-gray-600 mt-1">{{ $wrong->map(fn ($key) => VicobaControl::CHECKS[$key][0] ?? $key)->implode(', ') }}</span>@endif</td>
                <td>{{ $report->presented_on?->format('d M Y') ?? 'Not yet' }}</td>
                <td><div class="flex justify-end gap-2"><a href="{{ route('vicoba.control.paper', $report) }}" data-look="pdf" data-look-url="{{ route('vicoba.control.paper', $report) }}" data-look-name="Report {{ $report->report_no }}" class="kade-btn kade-btn-outline kade-btn-xs">PDF</a>
                    @if(! $report->presented_on || ($wrong->isNotEmpty() && ! $report->settled_on))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('mark{{ $report->id }}')">{{ $report->presented_on ? 'Settled' : 'Read' }}</button>@endif</div></td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-detective" title="No reports yet" subtitle="The person who checks writes the first one." /></td></tr>@endforelse</tbody></table></div></section>
    <section class="card p-5"><h2 class="font-semibold">What the books say</h2><p class="text-sm text-gray-600 mb-3">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}, after the last report.</p>
        <ul class="space-y-3 text-sm">@foreach($figures as $one)<li class="flex gap-3"><i class="ph-fill {{ $one['isBad'] ? 'ph-warning-circle text-amber-600' : 'ph-check-circle text-green-700' }} text-lg"></i><span class="min-w-0 flex-1">{{ $one['label'] }}</span><span class="tabular-nums font-medium text-right">{{ $one['value'] }}</span></li>@endforeach</ul></section>
</div>
@can('vicoba.decide')<x-modal id="person" icon="ph-user-focus" title="Who checks the books" subtitle="Not a leader, and never the one who agrees to loans, writes the books or keeps the money"><form method="POST" action="{{ route('vicoba.control.person', $group) }}" class="space-y-4">@csrf @method('PUT')
    @if($person && $person['member'])<p class="text-sm"><b>{{ $person['name'] }}</b> was chosen from the members. <a class="underline" href="{{ route('vicoba.leaders', ['group' => $group->id]) }}">Choose somebody else</a></p>
    @else<p class="text-sm text-gray-600">Write somebody from outside the group here. A member is chosen on <a class="underline" href="{{ route('vicoba.leaders', ['group' => $group->id]) }}">the page of the leaders</a>, as “Internal controller”.</p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Full name" name="name" required><x-form.input name="name" :value="old('name', $person['name'] ?? '')" required maxlength="160" /></x-field><x-field label="Phone" name="phone"><x-form.input name="phone" :value="old('phone', $person['phone'] ?? '')" /></x-field></div>@endif
    <x-field label="Schooling" name="education" required hint="The law asks for at least a form four certificate."><x-form.select name="education" required>@foreach(VicobaControlController::EDUCATION as $one)<option @selected(old('education', $person['education'] ?? '') === $one)>{{ $one }}</option>@endforeach</x-form.select></x-field>
    @include('vicoba._foot', ['id' => 'person', 'label' => 'Save'])</form></x-modal>@endcan
@if($person && $person['education'])<x-modal id="check" icon="ph-list-checks" title="New report" :subtitle="'By '.$person['name']" size="lg"><form method="POST" action="{{ route('vicoba.control.store', $group) }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-3 gap-4"><x-field label="From" name="from_day" required><x-form.input type="date" name="from_day" :value="old('from_day', $from->toDateString())" max="{{ $to->toDateString() }}" required /></x-field><x-field label="To" name="to_day" required><x-form.input type="date" name="to_day" :value="old('to_day', $to->toDateString())" max="{{ $to->toDateString() }}" required /></x-field><x-field label="Read to the members on" name="presented_on"><x-form.input type="date" name="presented_on" :value="old('presented_on')" max="{{ $to->toDateString() }}" /></x-field></div>
    <ul class="divide-y divide-gray-100 border border-gray-200 rounded-xl text-sm">@foreach(VicobaControl::CHECKS as $key => $part)<li class="flex items-center gap-4 p-3"><span class="flex-1"><b class="font-medium">{{ $part[0] }}</b><span class="block text-gray-600">{{ $part[1] }}</span></span>
        @foreach(['good' => 'In order', 'bad' => 'Not in order'] as $answer => $word)<label class="flex items-center gap-1.5 whitespace-nowrap"><input type="radio" name="checks[{{ $key }}]" value="{{ $answer }}" required @checked(old('checks.'.$key) === $answer)> {{ $word }}</label>@endforeach</li>@endforeach</ul>
    <x-field label="What was found" name="findings"><x-form.textarea name="findings" rows="3" maxlength="5000">{{ old('findings') }}</x-form.textarea></x-field>
    <x-field label="What the group should do" name="advice"><x-form.textarea name="advice" rows="3" maxlength="5000">{{ old('advice') }}</x-form.textarea></x-field>
    @include('vicoba._foot', ['id' => 'check', 'label' => 'Save the report'])</form></x-modal>@endif
@foreach($reports as $report)@if(! $report->presented_on || ! $report->settled_on)<x-modal :id="'mark'.$report->id" icon="ph-check-circle" :title="$report->presented_on ? 'It was put right' : 'Read to the members'" :subtitle="$report->report_no"><form method="POST" action="{{ route('vicoba.control.mark', $report) }}" class="space-y-4">@csrf @method('PUT')<input type="hidden" name="what" value="{{ $report->presented_on ? 'settled_on' : 'presented_on' }}">
    <x-field label="Day" name="day" required><x-form.input type="date" name="day" :value="today()->toDateString()" min="{{ $report->to_day->toDateString() }}" max="{{ today()->toDateString() }}" required /></x-field>@include('vicoba._foot', ['id' => 'mark'.$report->id, 'label' => 'Save'])</form></x-modal>@endif @endforeach
@endif
@endsection
