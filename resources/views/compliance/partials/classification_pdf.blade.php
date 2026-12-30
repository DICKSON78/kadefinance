@php $bot = ['BOT Licence: '.($institution?->bot_license_no ?? 'Pending'), implode(' · ', array_filter([$institution?->tin_no ? 'TIN: '.$institution->tin_no : null, $institution?->mfi_tier, $institution?->bot_supervision]))]; @endphp
<x-pdf.page title="Loan Classification & Provisioning Return" number="Bank of Tanzania, Microfinance Regulations 2019" :institution="$institution" :lines="$bot" :meta="['As at' => \Carbon\Carbon::parse($asOf)->format('d F Y'), 'Currency' => 'TZS']">
<table class="kpi"><tr>
    <td><span>Loans that perform badly</span><b>{{ number_format($return['npl']) }}</b><p>{{ $return['nplFrom'] }} and worse</p></td>
    <td><span>NPL ratio</span><b>{{ number_format($return['nplRatio'] * 100, 2) }}%</b><p>Of all that is owed</p></td>
    <td><span>Provision</span><b>{{ number_format($return['grand']['provision']) }}</b><p>For {{ number_format($return['grand']['count']) }} loans</p></td>
</tr></table>
<h3>Classification</h3>
<table class="itm"><thead><tr><th>Classification</th><th class="r">Loans</th><th class="r">Outstanding</th><th class="r">Rate</th><th class="r">Provision</th><th class="r">Net of provision</th></tr></thead><tbody>
@foreach($return['rows'] as $row)<tr class="{{ $row[0] === 'TOTAL' ? 'sub' : '' }}"><td>{{ $row[0] }}</td>@foreach(range(1, 5) as $at)<td class="r">{{ $row[$at] }}</td>@endforeach</tr>@endforeach
</tbody></table>
<div class="note">Certified correct and in accordance with the books of {{ $institution?->name ?? 'the Institution' }}.</div>
<x-pdf.signs :people="[['Prepared by', 'Name and signature'], ['Reviewed by Director', 'Name and signature'], ['Date', '']]" />
</x-pdf.page>
