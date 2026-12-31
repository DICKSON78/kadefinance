@extends('layouts.app')

@section('title', $schema['title'] . ' - BOT MSP2 Returns')

@section('content')
<div class="page-header no-print">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-invoice"></i>
        </div>
        <div>
            <h1>BOT MSP2 Returns Editor</h1>
            <p class="subtitle">{{ $botReturn->periodStart()->format('d M Y') }} – {{ $botReturn->periodEnd()->format('d M Y') }} · {{ $botReturn->quarterLabel() }} · {{ $institution?->name }}</p>
        </div>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('compliance.bot.index', ['year' => $year, 'quarter' => $quarter]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> All Returns</a>
        <a href="{{ route('compliance.bot.print', ['report' => $report, 'year' => $year, 'quarter' => $quarter]) }}" data-look="{{ $paperKind }}" data-look-url="{{ route('compliance.bot.print', ['report' => $report, 'year' => $year, 'quarter' => $quarter] + $paperView) }}" data-look-name="{{ $report }} return" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print / PDF</a>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body">
        <div class="kade-tabs flex-wrap">
            @foreach ($schemaList as $sc)
                <button type="button" data-tab="{{ $sc['id'] }}" class="kade-tab msp-tab-btn" onclick="mspTab('{{ $sc['id'] }}')" title="{{ $sc['title'] }}">
                    {{ strtoupper($sc['id']) }}
                </button>
            @endforeach
        </div>
    </div>
</div>

@foreach ($schemaList as $sc)
    @php
        $scFields = [];
        foreach ($sc['sections'] as $_sec) foreach ($_sec['fields'] as $_f) $scFields[$_f[0]] = ['label' => $_f[1], 'type' => $_f[2]];
        $scLookup = $entriesByReport[$sc['id']] ?? [];
        $scRefs = $referencesByReport[$sc['id']] ?? [];
        $rowKeyOf = fn($id) => $sc['refType'] . '_' . $id;
    @endphp
    <div id="panel-{{ $sc['id'] }}" class="msp-panel" style="display:none;">
        <form method="POST" action="{{ route('compliance.bot.save', ['report' => $sc['id']]) }}">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="quarter" value="{{ $quarter }}">

            <div class="card mb-6">
                <div class="card-header">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">{{ $sc['title'] }}</h3>
                        <p class="text-xs text-gray-400">{{ $sc['subtitle'] }}</p>
                    </div>
                    <span class="badge {{ $botReturn->isSubmitted() ? 'badge-gray' : 'badge-brand' }}">{{ $botReturn->isSubmitted() ? 'Locked' : 'Draft' }}</span>
                </div>
                <div class="card-body">
                    @if(!$botReturn->isSubmitted())
                        @if($sc['kind'] === 'single')
                            @foreach ($sc['sections'] as $section)
                                <div class="border-b border-gray-100 pb-4 mb-4 last:border-0 last:pb-0 last:mb-0">
                                    <h4 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">{{ $section['label'] }}</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                        @foreach ($section['fields'] as [$key, $label, $type])
                                            <div>
                                                <label class="kade-label">{{ $label }}</label>
                                                <x-form.input type="number" step="{{ $type === 'int' ? '1' : '0.01' }}" min="0" inputmode="decimal"
                                                       name="data[{{ $key }}]"
                                                       value="{{ old('data.'.$key, $scLookup['single'][$key] ?? '') }}" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        @else
                            @php $rowCols = $sc['sections'][0]['fields']; @endphp
                            <div class="overflow-x-auto">
                                <table class="kade-table">
                                    <thead>
                                        <tr>
                                            <th>{{ $sc['label'] }}</th>
                                            @foreach ($rowCols as $f)
                                                <th class="whitespace-nowrap">{{ $f[1] }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($scRefs as $ref)
                                            @php
                                                $rowKey = $rowKeyOf($ref['id']);
                                                $rowData = $scLookup[$rowKey] ?? [];
                                                $rowLabel = $ref['name'] ?? '';
                                                if (($sc['refType'] === 'district') && !empty($ref['region'] ?? '')) {
                                                    $rowLabel = $ref['region'] . ' — ' . $rowLabel;
                                                }
                                            @endphp
                                            <tr>
                                                <td class="font-medium text-gray-700 whitespace-nowrap">{{ $rowLabel }}</td>
                                                @foreach ($rowCols as $f)
                                                    <td>
                                                        <x-form.input type="number" step="{{ $f[2] === 'int' ? '1' : '0.01' }}" min="0" inputmode="decimal"
                                                               name="data[{{ $rowKey }}][{{ $f[0] }}]"
                                                               value="{{ old('data.'.$rowKey.'.'.$f[0], $rowData[$f[0]] ?? '') }}" />
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @if($sc['id'] === 'msp2_10')
                                <div class="border-t border-gray-100 mt-5 pt-5">
                                    <h4 class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">Add Another District</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                                        <div class="md:col-span-2">
                                            <label class="kade-label">Region / District</label>
                                            <x-form.select name="data[new][district_id]">
                                                <option value="">— Select district —</option>
                                                @php $regionName = null; @endphp
                                                @foreach ($districts as $d)
                                                    @php $rn = $d->region?->name ?? ''; @endphp
                                                    @if($rn !== $regionName)
                                                        @if($regionName !== null)</optgroup>@endif
                                                        <optgroup label="{{ $rn }}">
                                                        @php $regionName = $rn; @endphp
                                                    @endif
                                                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                                                @endforeach
                                                @if($regionName !== null)</optgroup>@endif
                                            </x-form.select>
                                        </div>
                                        @foreach ($rowCols as $f)
                                            <div>
                                                <label class="kade-label">{{ $f[1] }}</label>
                                                <x-form.input type="number" step="{{ $f[2] === 'int' ? '1' : '0.01' }}" min="0" inputmode="decimal"
                                                       name="data[new][{{ $f[0] }}]" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endif

                        <div class="mt-6 flex gap-2">
                            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save {{ strtoupper($sc['id']) }}</button>
                            <a href="{{ route('compliance.bot.print', ['report' => $sc['id'], 'year' => $year, 'quarter' => $quarter]) }}" data-look="{{ $paperKind }}" data-look-url="{{ route('compliance.bot.print', ['report' => $sc['id'], 'year' => $year, 'quarter' => $quarter] + $paperView) }}" data-look-name="{{ $sc['id'] }} return" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
                        </div>
                    @else
                        <p class="text-sm text-gray-500"><i class="ph ph-lock-simple"></i> This return was submitted and is locked. Reopen from the returns page to edit.</p>
                    @endif
                </div>
            </div>
        </form>
    </div>
@endforeach

<script>
    function mspTab(id) {
        document.querySelectorAll('.msp-panel').forEach(function (p) { p.style.display = 'none'; });
        document.querySelectorAll('.msp-tab-btn').forEach(function (b) { b.classList.remove('active'); });
        var panel = document.getElementById('panel-' + id);
        if (panel) panel.style.display = 'block';
        var btn = document.querySelector('[data-tab="' + id + '"]');
        if (btn) btn.classList.add('active');
    }
    document.addEventListener('DOMContentLoaded', function () {
        mspTab('{{ $report }}');
    });
</script>
@endsection