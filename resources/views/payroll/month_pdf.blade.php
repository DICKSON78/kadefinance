@php $n = fn ($amount) => number_format((float) $amount, 2); @endphp
<x-pdf.page title="Salaries" :number="\Carbon\Carbon::createFromFormat('!Y-m', $signing->ref)->format('F Y')" :institution="$institution" :meta="['Employees' => $salaries->count(), 'Approved on' => $signing->completed_at->format('d M Y')]">
<table class="itm"><thead><tr><th>Number</th><th>Employee</th><th>Position</th><th class="r">Gross</th><th class="r">Deductions</th><th class="r">Net pay</th></tr></thead>
<tbody>@foreach($salaries as $salary)<tr><td>{{ $salary->employee?->emp_no }}</td><td>{{ $salary->employee?->full_name }}</td><td>{{ $salary->employee?->designation }}</td><td class="r">{{ $n($salary->gross_pay) }}</td><td class="r">{{ $n($salary->total_deductions) }}</td><td class="r">{{ $n($salary->net_pay) }}</td></tr>@endforeach
<tr class="sub"><td colspan="3">Total (TZS)</td><td class="r">{{ $n($salaries->sum('gross_pay')) }}</td><td class="r">{{ $n($salaries->sum('total_deductions')) }}</td><td class="r">{{ $n($salaries->sum('net_pay')) }}</td></tr></tbody></table>
<x-pdf.signed :signing="$signing" />
</x-pdf.page>
