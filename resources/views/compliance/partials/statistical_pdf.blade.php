@php $bot = ['BOT Licence: '.($institution?->bot_license_no ?? 'Pending'), implode(' · ', array_filter([$institution?->tin_no ? 'TIN: '.$institution->tin_no : null, $institution?->mfi_tier, $institution?->bot_supervision]))]; @endphp
<x-pdf.page title="Quarterly Statistical Return" :number="$qtr.' '.$year" :institution="$institution" :lines="$bot" :meta="['Period' => \Carbon\Carbon::parse($data['periodStart'])->format('M Y').' – '.\Carbon\Carbon::parse($data['periodEnd'])->format('M Y')]">
<table class="itm"><thead><tr><th>Indicator</th><th class="r">Value</th></tr></thead><tbody>
@foreach($data['metrics'] as $label => $value)<tr><td>{{ $label }}</td><td class="r">{{ is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2), '0'), '.') : $value }}</td></tr>@endforeach
</tbody></table>
<div class="note">Submitted under the Bank of Tanzania (Financial Consumer Protection and Microfinance) Regulations.</div>
<x-pdf.signs :people="[['Prepared by', 'Name and signature'], ['Reviewed by Director', 'Name and signature'], ['Date', '']]" />
</x-pdf.page>
