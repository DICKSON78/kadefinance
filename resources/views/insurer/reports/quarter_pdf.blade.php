@php
    use App\Services\Insurance\Solvency;
    $money = fn ($amount): string => $amount < 0 ? '('.number_format(-$amount).')' : number_format($amount); $ratio = fn ($value): string => $value === null ? '—' : $value.'%';
@endphp
<x-pdf.page title="Quarter summary" :number="$period->start->format('M').' to '.$period->end->format('M Y')" :institution="$institution" :badge="$place['passes'] ? 'Solvent' : 'Short'" :meta="['From' => $period->start->format('d M Y'), 'To' => $period->end->format('d M Y')]">
<h3>Premium and claims</h3>
<table class="itm"><thead><tr><th>Class</th><th class="r">Written</th><th class="r">Ceded</th><th class="r">Earned</th><th class="r">Claims cost</th><th class="r">Claims paid</th><th class="r">Loss ratio</th></tr></thead><tbody>
@foreach($rows as $name => $row)<tr><td>{{ $name }}</td>@foreach(['written', 'ceded', 'earned', 'incurred', 'paid'] as $key)<td class="r">{{ $money($row[$key]) }}</td>@endforeach<td class="r">{{ $ratio($row['loss_ratio']) }}</td></tr>
@endforeach<tr><td><b>Total</b></td>@foreach(['written', 'ceded', 'earned', 'incurred', 'paid'] as $key)<td class="r"><b>{{ $money($totals[$key]) }}</b></td>@endforeach<td class="r"><b>{{ $ratio($totals['loss_ratio']) }}</b></td></tr></tbody></table>
<h3>Solvency on {{ $period->end->format('d M Y') }}</h3>
<table class="itm"><thead><tr><th>What</th><th class="r">TZS</th></tr></thead><tbody>
@foreach(['Assets that count' => $place['owned'], 'Liabilities' => $place['owed'], 'Assets above liabilities' => $place['over'], 'Net premium of the last 12 months' => $place['net'], 'Needed, '.Solvency::SHARE.'% of net premium' => $place['needed']] as $label => $amount)<tr><td>{{ $label }}</td><td class="r">{{ $money($amount) }}</td></tr>
@endforeach<tr><td><b>{{ $place['passes'] ? 'To spare' : 'Short by' }}</b></td><td class="r"><b>{{ number_format(abs($place['spare'])) }}</b></td></tr></tbody></table>
@if($place['left_out'] != 0)<p class="note">Assets of TZS {{ $money($place['left_out']) }} are in the accounts but are not counted here.</p>@endif
<p class="note">Amounts in TZS. This is the company's own summary, not the form of the authority.</p>
<x-pdf.signs :people="[['Prepared by', 'Name, signature and date', true], ['Approved by', 'Name, signature and date', true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
