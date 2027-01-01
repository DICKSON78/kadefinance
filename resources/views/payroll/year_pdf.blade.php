@php
    $n = fn ($amount) => number_format((float) $amount, 2);
    $columns = ['gross' => 'Gross pay', 'benefits' => 'Benefits', 'pension' => 'Pension', 'taxable' => 'Taxable pay', 'paye' => 'PAYE', 'heslb' => 'HESLB', 'net' => 'Net pay'];
    $columns = array_filter($columns, fn (string $key) => ! in_array($key, ['benefits', 'heslb'], true) || $months->sum($key) > 0, ARRAY_FILTER_USE_KEY);
@endphp
<x-pdf.page title="Pay and tax of the year" :number="$year" :institution="$institution" :meta="['Months' => $months->count(), 'Printed' => now()->format('d M Y')]">
<table class="itm"><thead><tr><th>Employee</th><th>Number</th><th>Position</th><th>TIN</th><th>Pension number</th></tr></thead><tbody><tr><td>{{ $employee->full_name }}</td><td>{{ $employee->emp_no }}</td><td>{{ $employee->designation ?: '—' }}</td><td>{{ $employee->tin ?: '—' }}</td><td>{{ $employee->nssf_no ?: '—' }}</td></tr></tbody></table>
<br>
<table class="itm"><thead><tr><th>Month</th>@foreach($columns as $label)<th class="r">{{ $label }}</th>@endforeach</tr></thead>
<tbody>@foreach($months as $row)<tr><td>{{ \Carbon\Carbon::createFromFormat('!Y-m', $row['month'])->format('F') }}</td>@foreach($columns as $key => $label)<td class="r">{{ $n($row[$key]) }}</td>@endforeach</tr>@endforeach
<tr class="sub"><td>Total (TZS)</td>@foreach($columns as $key => $label)<td class="r">{{ $n($months->sum($key)) }}</td>@endforeach</tr></tbody></table>
<p>PAYE was kept back from the pay and is handed over to the Tanzania Revenue Authority by the employer. Besides the share of the employee, the employer adds TZS {{ $n($months->sum('pension_employer')) }} to the pension of this year.</p>
<x-pdf.signs :people="[['For the employer', 'Name, position, signature and date', true]]" />
</x-pdf.page>
