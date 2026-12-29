{{-- Who the client is, and what credit bureaus say. --}}
@php $last = $client->checks->first(); $reports = $client->bureauReports; $report = $reports->first(); $manage = auth()->user()->can('clients.manage'); $credit = auth()->user()->can('credit.manage'); @endphp
<div id="checks" class="scroll-mt-24"></div>
<x-section icon="ph-identification-card" title="Identity">
    @if($last)
        <div class="flex justify-between items-start gap-3 text-sm"><div><p class="font-medium">{{ $last->passed ? 'Checked' : 'Not proved' }} on {{ $last->checked_on->format('d M Y') }}</p><p class="text-gray-600">{{ $last->risk }} risk, again on {{ $last->next_on->format('d M Y') }}. {{ $last->author?->name }}</p>@if($last->note)<p class="mt-1">{{ $last->note }}</p>@endif</div><span class="badge badge-{{ ! $last->passed ? 'red' : ($last->next_on->lt(today()) ? 'amber' : 'green') }} shrink-0">{{ ! $last->passed ? 'Not proved' : ($last->next_on->lt(today()) ? 'Due again' : 'Checked') }}</span></div>
        <ul class="text-sm mt-3 space-y-1">@foreach(\App\Models\ClientCheck::SEEN as $field => $label)<li class="flex gap-2 {{ $last->$field ? '' : 'text-gray-500' }}"><i class="ph {{ $last->$field ? 'ph-check text-green-700' : 'ph-minus' }} mt-0.5" aria-hidden="true"></i>{{ $label }}{{ $last->$field ? '' : ': no' }}</li>@endforeach</ul>
    @else<p class="text-sm text-gray-600">Not checked yet.</p>@endif
    @if($manage)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm mt-3" onclick="openModal('checkClient')">Check now</button>@endif
</x-section>
<x-section icon="ph-chart-bar" title="Credit bureau">
    @if($report)
        <p class="text-sm font-medium">{{ $report->bureau }}, {{ $report->reported_on->format('d M Y') }}{{ $report->reference ? ', '.$report->reference : '' }}</p>
        <dl class="text-sm mt-2 space-y-1.5">@foreach(\App\Models\BureauReport::FIGURES as $field => $label)@if($report->$field !== null)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium tabular-nums">{{ number_format((float) $report->$field) }}</dd></div>@endif @endforeach</dl>
        @if($report->note)<p class="text-sm mt-2">{{ $report->note }}</p>@endif
        @if($reports->count() > 1)<p class="text-sm text-gray-600 mt-2">Before: {{ $reports->skip(1)->take(4)->map(fn ($one) => $one->reported_on->format('d M Y').($one->score !== null ? ' ('.$one->score.')' : ''))->implode(', ') }}</p>@endif
    @else<p class="text-sm text-gray-600">No report yet.</p>@endif
    @if($credit)@if($client->consent_shared)<div class="flex flex-wrap gap-2 mt-3">@if($bureauConnected)<form method="POST" action="{{ route('clients.bureau.fetch', $client) }}" data-confirm="Ask the credit bureau now? It may cost money.">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Ask the bureau</button></form>@endif<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('bureauReport')">Write a report</button></div>
    @else<p class="text-sm mt-3">The client must first agree that credit information is shared.</p>@endif @endif
</x-section>
@if($manage)<x-modal id="checkClient" icon="ph-identification-card" title="Check who the client is" subtitle="{{ $client->full_name }}"><form method="POST" action="{{ route('clients.checks.store', $client) }}" class="space-y-4">@csrf
    <p class="text-sm">{{ implode(' ', array_filter([$client->id_type, $client->id_number])) ?: 'No ID number is written for this client.' }}</p>
    @foreach(\App\Models\ClientCheck::SEEN as $field => $label)<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="{{ $field }}" value="1"> {{ $label }}</label>@endforeach
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Risk" name="risk" required :hint="$client->is_pep ? 'High, for they hold a public office' : null"><x-form.select id="risk" name="risk">@foreach(\App\Models\ClientCheck::RISKS as $key => $label)<option value="{{ $key }}" @selected($client->is_pep && $key === 'High')>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Result" name="passed" required><x-form.select id="passed" name="passed"><option value="1">They are who they say</option><option value="0">Not proved</option></x-form.select></x-field></div>
    <x-field label="Note" name="check_note"><x-form.input id="check_note" name="note" maxlength="255" /></x-field>@include('insurer._buttons', ['modal' => 'checkClient', 'label' => 'Save'])</form></x-modal>@endif
@if($credit && $client->consent_shared)<x-modal id="bureauReport" icon="ph-chart-bar" title="Report of a credit bureau" size="lg"><form method="POST" action="{{ route('clients.bureau.store', $client) }}" enctype="multipart/form-data" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Bureau" name="bureau" required><x-form.input id="bureau" name="bureau" maxlength="255" value="{{ old('bureau', $report?->bureau) }}" required /></x-field><x-field label="Date of the report" name="reported_on" required><x-form.input type="date" id="reported_on" name="reported_on" max="{{ today()->toDateString() }}" value="{{ old('reported_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Report number" name="reference"><x-form.input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}" /></x-field>
        @foreach(\App\Models\BureauReport::FIGURES as $field => $label)<x-field :label="$label" :name="'b_'.$field"><x-form.input type="number" :id="'b_'.$field" name="{{ $field }}" min="0" step="{{ in_array($field, ['total_debt', 'late_amount']) ? 'any' : 1 }}" value="{{ old($field) }}" /></x-field>@endforeach</div>
    <x-field label="Note" name="b_note"><x-form.input id="b_note" name="note" maxlength="255" /></x-field><x-field label="The report itself" name="b_file"><input type="file" id="b_file" name="file" class="kade-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"></x-field>
    @include('insurer._buttons', ['modal' => 'bureauReport', 'label' => 'Save'])</form></x-modal>@endif
