{{-- What credit bureaus say about a client. --}}
@php $reports = $client->bureauReports; $report = $reports->first(); $credit = auth()->user()->can('credit.manage'); @endphp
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
@if($credit && $client->consent_shared)<x-modal id="bureauReport" icon="ph-chart-bar" title="Report of a credit bureau" size="lg"><form method="POST" action="{{ route('clients.bureau.store', $client) }}" enctype="multipart/form-data" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Bureau" name="bureau" required><x-form.input id="bureau" name="bureau" maxlength="255" value="{{ old('bureau', $report?->bureau) }}" required /></x-field><x-field label="Date of the report" name="reported_on" required><x-form.input type="date" id="reported_on" name="reported_on" max="{{ today()->toDateString() }}" value="{{ old('reported_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Report number" name="reference"><x-form.input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}" /></x-field>
        @foreach(\App\Models\BureauReport::FIGURES as $field => $label)<x-field :label="$label" :name="'b_'.$field"><x-form.input type="number" :id="'b_'.$field" name="{{ $field }}" min="0" step="{{ in_array($field, ['total_debt', 'late_amount']) ? 'any' : 1 }}" value="{{ old($field) }}" /></x-field>@endforeach</div>
    <x-field label="Note" name="b_note"><x-form.input id="b_note" name="note" maxlength="255" /></x-field><x-field label="The report itself" name="b_file"><input type="file" id="b_file" name="file" class="kade-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx"></x-field>
    @include('insurer._buttons', ['modal' => 'bureauReport', 'label' => 'Save'])</form></x-modal>@endif
