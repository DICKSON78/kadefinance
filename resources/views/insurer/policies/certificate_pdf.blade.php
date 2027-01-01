<x-pdf.page title="Certificate of motor insurance" :number="$policy->policy_no" :institution="$institution" :meta="['Cover from' => $policy->starts_on->format('d M Y').', 00:00', 'Cover to' => $policy->ends_on->format('d M Y').', 24:00']">
<div class="lb">Insured</div><div class="big">{{ $policy->customer->name }}</div>{{ $policy->customer->phone }}
<p class="txt" style="margin:4mm 0">{{ $institution->name }} insures the vehicle below under policy <b>{{ $policy->policy_no }}</b>, {{ $policy->product->name }}.</p>
<table class="itm"><thead><tr><th>Vehicle</th><th class="r">Details</th></tr></thead><tbody>
@foreach(array_filter(['Registration number' => $item->identifier, 'Vehicle' => $item->vehicle() ?: $item->description, 'Chassis number' => $item->chassis, 'Covered from' => $item->added_on?->format('d M Y'), 'Sum insured' => 'TZS '.number_format((float) $item->sum_insured), 'Sticker number' => $item->sticker_no, 'Cover note number' => $item->cover_note_no]) as $label => $value)<tr><td>{{ $label }}</td><td class="r"><b>{{ $value }}</b></td></tr>
@endforeach</tbody></table>
<p class="note">The policy and its terms stay as they are. Report a loss at once, and in writing within {{ \App\Models\Insurance\Claim::REPORT_DAYS }} days.</p>
<x-pdf.signs :people="[['Name and signature', 'For '.$institution->name, true]]" :stamp="\App\Services\Stamp::onPaper($institution)" />
</x-pdf.page>
