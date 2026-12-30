@php
    $fields = [];
    foreach ($schema['sections'] as $section) { foreach ($section['fields'] as $field) { $fields[$field[0]] = ['label' => $field[1], 'type' => $field[2]]; } }
    $show = fn ($value, string $type): string => match ($type) {
        'rate' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%', 'int' => number_format((float) $value), default => number_format((float) $value, 2),
    };
    $bot = ['BOT Licence: '.($institution?->bot_license_no ?? '—'), implode(' · ', array_filter([$institution?->tin_no ? 'TIN: '.$institution->tin_no : null, $institution?->mfi_tier]))];
    $figures = $entries->first()?->data ?? [];
@endphp
<x-pdf.page :title="Str::after($schema['title'], '— ')" :number="'Bank of Tanzania, '.strtoupper($schema['id'])" :size="$wide ? 'A4 landscape' : 'A4'" :badge="$botReturn->status" :institution="$institution" :lines="$bot" :meta="['Quarter ended' => $botReturn->periodEnd()->format('d F Y')]">
<p class="txt">{{ $schema['subtitle'] }}</p>
@if($schema['kind'] === 'single' && count($figures))
    @foreach($schema['sections'] as $section)
        <h3>{{ $section['label'] }}</h3>
        <table class="itm"><tbody>@foreach($section['fields'] as [$key, $label, $type])<tr><td>{{ $label }}</td><td class="r" style="width:30%">{{ $show($figures[$key] ?? 0, $type) }}</td></tr>@endforeach</tbody></table>
    @endforeach
@elseif($schema['kind'] === 'single' || $entries->isEmpty())
    <div class="note">Nothing is written for this quarter yet.</div>
@elseif($schema['id'] === 'msp2_07')
    <table class="itm" style="margin-top:4mm"><thead><tr><th>Bank or financial institution</th><th>Transaction type</th><th>Currency</th><th class="r">Amount (TZS equivalent)</th></tr></thead><tbody>
    @foreach($entries as $entry)<tr><td>{{ $entry->reference_label }}</td><td>{{ $entry->data['transaction_type'] ?? '—' }}</td><td>{{ ($entry->data['currency'] ?? '') === 'TZS' ? 'TZS' : 'Foreign Currency' }}</td><td class="r">{{ number_format((float) ($entry->data['amount'] ?? 0), 2) }}</td></tr>@endforeach
    </tbody></table>
@else
    <table class="itm {{ count($fields) > 6 ? 'tight' : '' }}" style="margin-top:4mm"><thead><tr><th>{{ $schema['label'] }}</th>@foreach($fields as $field)<th class="r">{{ $field['label'] }}</th>@endforeach</tr></thead><tbody>
    @foreach($entries as $entry)<tr><td>{{ $entry->reference_label }}</td>@foreach($fields as $key => $field)<td class="r">{{ $show($entry->data[$key] ?? 0, $field['type']) }}</td>@endforeach</tr>@endforeach
    </tbody></table>
@endif
@if($signing)<x-pdf.signed :signing="$signing" />@else<x-pdf.signs :people="[['Prepared by', 'Name and signature'], ['Reviewed by Director', 'Name and signature'], ['Date', '']]" />@endif
</x-pdf.page>
