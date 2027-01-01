@php $n = fn ($number): string => number_format((float) $number); @endphp
<x-pdf.page title="Monthly complaints" :number="$month->format('F Y')" badge="Form No. 2" :institution="$institution" :meta="['Date of submission' => $filing?->sent_on->format('d M Y') ?? 'Not sent yet', 'Due' => $month->copy()->addMonth()->day(\App\Services\ComplaintDesk::REPORT_DAY)->format('d M Y')]">
<p class="quiet" style="margin:0 0 4mm">Third schedule, Bank of Tanzania Guidelines on handling complaints of financial consumers, 2025.</p>
<table class="itm"><thead><tr><th style="width:8%">S/N</th><th>Service or product</th><th class="r">Complaints</th><th class="r">Amount (TZS)</th><th class="r">Resolved</th><th class="r">Not resolved</th><th class="r">Withdrawn</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $loop->iteration }}</td><td>{{ $row['service'] }}</td><td class="r">{{ $row['count'] }}</td><td class="r">{{ $n($row['amount']) }}</td><td class="r">{{ $row['resolved'] }}</td><td class="r">{{ $row['not_resolved'] }}</td><td class="r">{{ $row['withdrawn'] }}</td></tr>@empty<tr><td colspan="7">No complaint was received this month.</td></tr>@endforelse
<tr class="sub"><td></td><td>Total</td><td class="r">{{ $rows->sum('count') }}</td><td class="r">{{ $n($rows->sum('amount')) }}</td><td class="r">{{ $rows->sum('resolved') }}</td><td class="r">{{ $rows->sum('not_resolved') }}</td><td class="r">{{ $rows->sum('withdrawn') }}</td></tr></tbody></table>
<p class="quiet">Those still open are counted as not resolved.</p>
<x-pdf.signs :people="[['Name and signature', 'For '.$institution->name, true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
