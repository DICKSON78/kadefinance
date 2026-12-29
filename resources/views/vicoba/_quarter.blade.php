{{-- Third Schedule of GN 678 of 2019, the same on the screen and in the PDF. --}}
@php $r = $report; $profile = $group->council_profile ?? []; $n = fn ($amount) => number_format((float) $amount); $row = 'text-right tabular-nums'; @endphp
<h3>Part A: Particulars of the group</h3>
<table class="kade-table kade-table-dense"><tbody>
    @foreach(['Name of the group' => $legal, 'Registration number' => $profile['registration_no'] ?? 'Not written yet', 'Ward' => $profile['ward'] ?? '', 'District or council' => $profile['council'] ?? '', 'Members' => $r['members']['total'].' (males '.$r['members']['Males'].', females '.$r['members']['Females'].')', 'Meetings in the quarter' => $r['meetings']->count().($r['attendance']->sum() ? ', '.round(($r['attendance']->get('Present', 0) + $r['attendance']->get('Late', 0)) / $r['attendance']->sum() * 100).'% of members came' : '')] as $label => $text)<tr><td>{{ $label }}</td><td>{{ $text }}</td></tr>@endforeach
</tbody></table>
<h3>Part B: Number of loans</h3>
<table class="kade-table kade-table-dense"><thead><tr><th></th><th class="{{ $row }}">Opening balance</th><th class="{{ $row }}">During the quarter</th><th class="{{ $row }}">Closing balance</th></tr></thead><tbody>
    @foreach($r['numbers'] as $who => $line)<tr><td>Loans issued to {{ strtolower($who) }}</td>@foreach($line as $cell)<td class="{{ $row }}">{{ $n($cell) }}</td>@endforeach</tr>@endforeach
    <tr><td><b>Total</b></td>@foreach([0, 1, 2] as $at)<td class="{{ $row }}"><b>{{ $n(array_sum(array_column($r['numbers'], $at))) }}</b></td>@endforeach</tr></tbody></table>
<h3>Part C: Value of loans (TZS)</h3>
@php $lost = array_sum(array_column($r['values'], 3)) > 0; $columns = $lost ? [0, 1, 2, 3, 4] : [0, 1, 2, 4]; @endphp
<table class="kade-table kade-table-dense"><thead><tr><th></th><th class="{{ $row }}">Opening balance</th><th class="{{ $row }}">Disbursed</th><th class="{{ $row }}">Repaid</th>@if($lost)<th class="{{ $row }}">Written off</th>@endif<th class="{{ $row }}">Closing balance</th></tr></thead><tbody>
    @foreach($r['values'] as $who => $line)<tr><td>Loans issued to {{ strtolower($who) }}</td>@foreach($columns as $at)<td class="{{ $row }}">{{ $n($line[$at]) }}</td>@endforeach</tr>@endforeach
    <tr><td><b>Total</b></td>@foreach($columns as $at)<td class="{{ $row }}"><b>{{ $n(array_sum(array_column($r['values'], $at))) }}</b></td>@endforeach</tr></tbody></table>
@foreach(['Part D: Members subscriptions, contributions and borrowings by the group (TZS)' => $r['contributions'], 'Part E: Earnings report (TZS)' => $r['earnings']] as $title => $lines)
<h3>{{ $title }}</h3>
<table class="kade-table kade-table-dense"><thead><tr><th></th><th class="{{ $row }}">Opening balance</th><th class="{{ $row }}">During the quarter</th><th class="{{ $row }}">Closing balance</th></tr></thead><tbody>
    @foreach($lines as $label => $line)@php $strong = str_contains($label, 'otal') || $label === 'Net earnings'; @endphp<tr><td>{!! $strong ? '<b>'.e($label).'</b>' : e($label) !!}</td>@foreach($line as $cell)<td class="{{ $row }}">{!! $strong ? '<b>'.$n($cell).'</b>' : $n($cell) !!}</td>@endforeach</tr>@endforeach</tbody></table>
@endforeach
