{{-- A loan that follows the sales of a business. --}}
@php $running = in_array($loan->status, ['Disbursed', 'Active'], true); $mayWrite = $running && auth()->user()->can('loans.follow_up'); @endphp
<section class="card mb-4">
    <div class="card-header flex flex-wrap justify-between items-center gap-2"><h2 class="font-semibold">Sales of the business</h2>@if($mayWrite)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('salesModal')"><i class="ph ph-plus"></i> Write sales</button>@endif</div>
    <div class="card-body text-sm">
        <p>{{ (float) $loan->sales_share }}% of the sales repays the loan. Expected sales: TZS {{ number_format((float) $loan->expected_sales) }} a month.</p>
        @if($salesDue > 0)<p class="mt-2">To collect from the sales written so far: <strong>TZS {{ number_format($salesDue) }}</strong></p>@endif
    </div>
    @if($loan->salesChecks->isNotEmpty())<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Period</th><th class="text-right">Expected</th><th class="text-right">Received</th><th></th></tr></thead><tbody>
        @foreach($loan->salesChecks as $check)<tr><td>{{ $check->starts_on->format('d M') }} to {{ $check->ends_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($check->expected) }}</td><td class="text-right tabular-nums">{{ number_format($check->received) }}</td><td><span class="badge badge-{{ ['Good' => 'green', 'Near' => 'amber', 'Breach' => 'red'][$check->result] }}">{{ ['Good' => 'On course', 'Near' => 'A little low', 'Breach' => 'Off course'][$check->result] }}</span></td></tr>@endforeach
    </tbody></table></div>@endif
    @if($loan->sales->isNotEmpty())<div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Sales of</th><th class="text-right">Sold</th><th class="text-right">For the loan</th><th></th></tr></thead><tbody>
        @foreach($loan->sales as $sale)<tr><td>{{ $sale->starts_on->format('d M') }} to {{ $sale->ends_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($sale->sales) }}</td><td class="text-right tabular-nums">{{ number_format($sale->due) }}</td><td class="text-right">@if($mayWrite)<form method="POST" action="{{ route('loans.sales.destroy', $sale) }}" data-confirm="Remove these sales?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn" aria-label="Remove"><i class="ph ph-trash"></i></button></form>@endif</td></tr>@endforeach
    </tbody></table></div>@endif
</section>
@if($mayWrite)@php $next = $loan->sales->first()?->ends_on->copy()->addDay() ?? $loan->disbursement_date; @endphp
<x-modal id="salesModal" icon="ph-storefront" title="Sales of the business"><form method="POST" action="{{ route('loans.sales.store', $loan) }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="From" name="sales_from" required><x-form.input type="date" id="sales_from" name="starts_on" value="{{ $next->toDateString() }}" max="{{ today()->toDateString() }}" required /></x-field><x-field label="To" name="sales_to" required><x-form.input type="date" id="sales_to" name="ends_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required /></x-field></div>
    <x-field label="Sold in all (TZS)" name="sales_amount" required><x-form.input type="number" id="sales_amount" name="sales" min="0" step="any" required /></x-field>
    @include('insurer._buttons', ['modal' => 'salesModal', 'label' => 'Save'])</form></x-modal>@endif
