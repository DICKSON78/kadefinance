@extends('layouts.app')
@section('title', 'Duties and training - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="Duties and training" subtitle="What the law asks for again and again, and the proof that it was done"><x-slot:actions>
    @if(! $isInsurer && $duties->isNotEmpty())<form method="POST" action="{{ route('compliance.duties.usual') }}">@csrf<button type="submit" class="kade-btn kade-btn-outline">Add the usual ones</button></form>@endif
    <button type="button" class="kade-btn kade-btn-primary" onclick="openDuty()"><i class="ph ph-plus"></i> New duty</button></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-list-checks" label="Duties" :value="number_format($duties->count())" hint2="Followed here" />
    <x-stat-card icon="ph-warning" label="Past the day" :value="number_format($late)" hint2="To be done now" />
    <x-stat-card icon="ph-clock-countdown" label="Coming" :value="number_format($soon)" hint2="Within 30 days" />
    <x-stat-card icon="ph-check-circle" label="Done this year" :value="number_format($done)" hint2="With a record" />
</div>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Duty</th><th>How often</th><th>Who</th><th>Last done</th><th>Next by</th><th></th></tr></thead><tbody>
@forelse($duties as $duty)@php $last = $duty->records->first(); @endphp<tr>
    <td class="min-w-64 font-medium">{{ $duty->name }}@if($duty->law)<span class="block text-xs font-normal text-gray-600">{{ $duty->law }}</span>@endif</td>
    <td class="whitespace-nowrap">{{ $duty->every_months === 12 ? 'Every year' : ($duty->every_months === 1 ? 'Every month' : 'Every '.$duty->every_months.' months') }}</td>
    <td class="whitespace-nowrap">{{ $duty->user?->name ?? '—' }}</td>
    <td class="whitespace-nowrap">@if($last)<button type="button" class="font-medium text-[#4E5186] hover:underline" onclick="openModal('records{{ $duty->id }}')">{{ $last->done_on->format('d M Y') }}</button>@if($duty->records->count() > 1)<span class="block text-xs text-gray-600">{{ $duty->records->count() }} records</span>@endif @else Never @endif</td>
    <td class="whitespace-nowrap"><span class="badge badge-{{ $duty->isLate() ? 'red' : ($duty->next_on->lte(today()->addDays(30)) ? 'amber' : 'green') }}">{{ $duty->next_on->format('d M Y') }}</span></td>
    <td class="text-right whitespace-nowrap"><button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="dutyDone(@js(route('compliance.duties.done', $duty)), @js($duty->name))">Done</button>
        <button type="button" class="kade-icon-btn" title="Edit" aria-label="Edit" onclick="openDuty(@js(route('compliance.duties.update', $duty)), @js($duty->only(['name', 'law', 'every_months', 'user_id']) + ['next_on' => $duty->next_on->toDateString()]))"><i class="ph ph-pencil-simple"></i></button>
        @if(! $last)<form method="POST" action="{{ route('compliance.duties.destroy', $duty) }}" class="inline" data-confirm="Take this duty away?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn" title="Delete" aria-label="Delete"><i class="ph ph-trash"></i></button></form>@endif</td>
</tr>@empty<tr><td colspan="6"><x-empty icon="ph-calendar-check" title="No duties yet" :subtitle="$isInsurer ? 'Add what your authority asks for.' : 'Start with the five that the law asks of every lender.'" />@if(! $isInsurer)<form method="POST" action="{{ route('compliance.duties.usual') }}" class="flex justify-center pb-6">@csrf<button type="submit" class="kade-btn kade-btn-primary">Add the usual ones</button></form>@endif</td></tr>@endforelse
</tbody></table></div></section>
@foreach($duties as $duty)@if($duty->records->isNotEmpty())<x-modal id="records{{ $duty->id }}" icon="ph-calendar-check" :title="$duty->name" size="lg"><ul class="space-y-3">@foreach($duty->records as $record)<li class="rounded-xl bg-[#EDF0F9] p-4 text-sm"><p class="font-semibold">{{ $record->done_on->format('d M Y') }} <span class="font-normal text-gray-600">{{ $record->author?->name }}</span></p>
    @if($record->note)<p class="mt-1 whitespace-pre-line">{{ $record->note }}</p>@endif @if($record->people)<p class="mt-1 text-gray-700">{{ count($record->people) }} took part: {{ implode(', ', $record->people) }}</p>@endif
    @foreach($record->documents as $file)<a href="{{ route('documents.show', $file) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 mt-2 font-medium text-[#4E5186] hover:underline"><i class="ph ph-paperclip"></i> {{ $file->name }}</a>@endforeach</li>@endforeach</ul></x-modal>@endif @endforeach
<x-modal id="duty" icon="ph-calendar-check" title="Duty"><form method="POST" class="space-y-4">@csrf<input type="hidden" name="_method" value="POST">
    <x-field label="What has to be done" name="duty_name" required><x-form.input id="duty_name" name="name" maxlength="160" required /></x-field><x-field label="Who asks for it" name="duty_law"><x-form.input id="duty_law" name="law" maxlength="255" placeholder="The law, or your own policy" /></x-field>
    <div class="grid sm:grid-cols-3 gap-4"><x-field label="Every (months)" name="duty_every" required><x-form.input type="number" id="duty_every" name="every_months" min="1" max="60" value="12" required /></x-field><x-field label="Next by" name="duty_next" required><x-form.input type="date" id="duty_next" name="next_on" value="{{ today()->addDays(30)->toDateString() }}" required /></x-field>
    <x-field label="Who sees to it" name="duty_user"><x-form.select id="duty_user" name="user_id"><option value="">Nobody</option>@foreach($staff as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach</x-form.select></x-field></div>
    @include('insurer._buttons', ['modal' => 'duty', 'label' => 'Save'])</form></x-modal>
<x-modal id="dutyDone" icon="ph-check-circle" title="Done" size="lg"><form method="POST" enctype="multipart/form-data" class="space-y-4">@csrf<p class="text-sm font-medium" data-name></p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Day" name="done_on" required><x-form.input type="date" id="done_on" name="done_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field><x-field label="Proof" name="file" hint="Attendance list, certificate or the paper itself"><input type="file" id="file" name="file" class="kade-input"></x-field></div>
    <fieldset><legend class="form-label">Who took part</legend><div class="grid sm:grid-cols-2 gap-x-4 gap-y-2 max-h-48 overflow-y-auto rounded-xl bg-[#F6F7FB] p-3">@foreach($staff as $one)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="people[]" value="{{ $one->id }}"> {{ $one->name }}</label>@endforeach</div></fieldset>
    <x-field label="What was done" name="note"><x-form.textarea id="note" name="note" rows="3" maxlength="2000"></x-form.textarea></x-field>@include('insurer._buttons', ['modal' => 'dutyDone', 'label' => 'Save'])</form></x-modal>
@push('scripts')<script>
    function openDuty(url = @js(route('compliance.duties.store')), values = null) { const form = document.querySelector('#duty form'); form.reset(); form.action = url; form.elements._method.value = values ? 'PUT' : 'POST'; Object.entries(values ?? {}).forEach(([name, value]) => { form.elements[name].value = value ?? ''; }); openModal('duty'); }
    function dutyDone(url, name) { const form = document.querySelector('#dutyDone form'); form.action = url; form.querySelector('[data-name]').textContent = name; openModal('dutyDone'); }
</script>@endpush
@endsection
