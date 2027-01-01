@extends('layouts.app')

@section('title', $policy->number().' - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    use App\Services\Insurance\Rating;
    use App\Support\Money;
    $quote = $policy->isQuote();
    $balance = $quote ? 0 : $policy->balance();
    $overdue = $quote ? 0 : $policy->overdueOn(today()->toDateString());
    $live = $policy->status === 'Active' && $policy->ends_on->gte(today());
    $isMotor = $policy->product->isMotor();
    $activeItems = $policy->items->whereNull('removed_on');
    $itemNames = Product::ITEMS[$policy->product->class] ?? ['Item', 'Number or address'];
@endphp
<x-page-head :title="$policy->number()" :subtitle="e($policy->product->name).' for '.e($policy->customer->name)" :backUrl="$quote ? route('ins.quotes') : route('ins.policies.index')">
    <x-slot:actions>
        <a href="{{ route('ins.policies.document', $policy) }}" data-look="page" data-look-url="{{ route('ins.policies.document', $policy) }}" data-look-name="{{ $policy->number() }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> {{ $quote ? 'Quotation' : 'Policy document' }}</a>
        @if($quote)
            <x-record-actions kind="ins-quotation" :record="$policy" labels />
            @can('ins.underwrite')
                @if($policy->status !== 'Declined')
                    <a href="{{ route('ins.policies.edit', $policy) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>
                    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('decline')">Decline</button>
                @endif
                @if(in_array($policy->status, ['Quotation', 'Approved'], true))
                    <form method="POST" action="{{ route('ins.policies.issue', $policy) }}" data-confirm="Issue this policy? The premium of TZS {{ number_format($charges['total']) }} is charged to {{ $policy->customer->name }}.">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-seal-check"></i> Issue policy</button></form>
                @endif
            @endcan
            @if($policy->status === 'Referred')
                @can('ins.approve')<form method="POST" action="{{ route('ins.policies.decide', $policy) }}">@csrf<input type="hidden" name="decision" value="approve"><button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Approve</button></form>@endcan
            @endif
        @else
            @if($live)
                @can('ins.underwrite')
                    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('cancelPolicy')">Cancel policy</button>
                    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('endorse')"><i class="ph ph-pencil-simple"></i> Change cover</button>
                @endcan
            @endif
            @if($policy->status === 'Active' && ! $policy->renewal && $policy->ends_on->lte(today()->addDays(90)))
                @can('ins.underwrite')<form method="POST" action="{{ route('ins.policies.renew', $policy) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-clockwise"></i> Renew</button></form>@endcan
            @endif
            @can('ins.claims')<a href="{{ route('ins.claims.create', ['policy' => $policy->id]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-first-aid-kit"></i> Report a claim</a>@endcan
            @if(abs($balance) >= 0.01)
                @can('ins.cash')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('receipt')"><i class="ph ph-money"></i> {{ $balance > 0 ? 'Receive premium' : 'Pay refund' }}</button>@endcan
            @endif
        @endif
    </x-slot:actions>
</x-page-head>
<x-hero :of="$policy->customer" :title="$policy->customer->name" :over="$policy->product->name" :status="$policy->stage()" :tone="$policy->tone()" :facts="[['ph-hash', $policy->number()], ['ph-phone', $policy->customer->phone], ['ph-calendar-blank', $policy->starts_on?->format('d M Y').' to '.$policy->ends_on?->format('d M Y')]]" />

@if($policy->status === 'Referred')
    <div class="notice notice-info mb-4"><span><strong>Waiting for a director.</strong> {{ implode('. ', $policy->referral ?? []) }}.</span></div>
@elseif($policy->status === 'Declined')
    <div class="notice notice-danger mb-4"><span><strong>Declined.</strong> {{ $policy->decision_note }}</span></div>
@elseif($policy->status === 'Cancelled')
    <div class="notice notice-danger mb-4"><span><strong>Cancelled from {{ $policy->cancelled_on->format('d M Y') }}.</strong> {{ $policy->cancel_reason }}</span></div>
@elseif($overdue > 0)
    <div class="notice notice-danger mb-4"><span><strong>TZS {{ number_format($overdue) }} of premium is late.</strong></span></div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-scales" label="Sum insured" :value="Money::short($policy->sum_insured)" :hint2="$activeItems->count().' '.Str::plural('item', $activeItems->count())" />
    <x-stat-card icon="ph-money" :label="$quote ? 'To pay' : 'Charged'" :value="Money::short($quote ? $charges['total'] : $policy->billed())" hint2="Taxes included" />
    @if($quote)
        <x-stat-card icon="ph-percent" label="Commission" :value="Money::short($charges['commission'])" :hint2="$policy->intermediary?->name ?? 'Sold by the company'" />
        <x-stat-card icon="ph-share-network" label="Kept by the company" :value="round($plan['own'] * 100, 2).'%'" hint2="The rest goes to reinsurers" />
    @else
        <x-stat-card icon="ph-hourglass-medium" :label="$balance < 0 ? 'Owed to customer' : 'Still to pay'" :value="Money::short(abs($balance))" :hint2="Money::short($policy->received()).' received'" />
        <x-stat-card icon="ph-calendar" label="Premium for days ahead" :value="Money::short($unearned)" :hint2="$live ? (int) today()->diffInDays($policy->ends_on).' days left' : 'The policy is not running'" />
    @endif
</div>

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">What is insured</h2></div>
            <div class="overflow-x-auto"><table class="kade-table">
                <thead><tr><th>{{ $itemNames[0] }}</th><th>{{ $itemNames[1] }}</th><th class="text-right">Sum insured</th><th class="text-right">Rate</th>@if($isMotor)<th></th>@endif</tr></thead>
                <tbody>@foreach($policy->items as $item)
                    <tr class="{{ $item->removed_on ? 'text-gray-500' : '' }}">
                        <td>{{ $item->description }}@if($item->removed_on)<span class="block text-xs">Covered until {{ $item->removed_on->copy()->subDay()->format('d M Y') }}</span>@elseif($item->added_on?->gt($policy->starts_on))<span class="block text-xs text-gray-600">From {{ $item->added_on->format('d M Y') }}</span>@endif</td>
                        <td>{{ $item->identifier ?? '—' }}@if($isMotor)@foreach(array_filter([$item->vehicle(), $item->chassis ? 'Chassis '.$item->chassis : null, $item->sticker_no ? 'Sticker '.$item->sticker_no : null, $item->cover_note_no ? 'Cover note '.$item->cover_note_no : null]) as $line)<span class="block text-xs text-gray-600">{{ $line }}</span>@endforeach @endif</td><td class="text-right tabular-nums">{{ number_format($item->sum_insured) }}</td><td class="text-right tabular-nums">{{ Rating::percent($item->rate) }}</td>
                        @if($isMotor)<td class="text-right whitespace-nowrap">@if(! $item->removed_on)
                            @if($policy->status === 'Active')<button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Certificate of {{ $item->identifier ?? $item->description }}" title="Certificate" data-look="page" data-look-url="{{ route('ins.policies.certificate', [$policy, $item]) }}" data-look-name="Certificate {{ $item->identifier }}"><i class="ph ph-certificate"></i></button>@endif
                            @can('ins.underwrite')<button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Vehicle papers of {{ $item->identifier ?? $item->description }}" title="Vehicle papers" onclick="openModal('vehicle{{ $item->id }}')"><i class="ph ph-pencil-simple"></i></button>@endcan
                        @endif</td>@endif
                    </tr>
                @endforeach</tbody>
            </table></div>
        </section>

        @if($policy->beneficiaries->isNotEmpty())
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Beneficiaries</h2></div>
                <div class="divide-y divide-gray-100">@foreach($policy->beneficiaries as $person)<div class="flex justify-between gap-3 px-5 py-3 text-sm"><span><span class="font-medium">{{ $person->name }}</span><span class="block text-xs text-gray-600">{{ $person->relationship }}{{ $person->phone ? ', '.$person->phone : '' }}</span></span><span class="font-semibold tabular-nums">{{ Rating::percent($person->share) }}</span></div>@endforeach</div>
            </section>
        @endif

        @unless($quote)
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Premium charged and given back</h2></div>
                <div class="overflow-x-auto"><table class="kade-table">
                    <thead><tr><th>Note</th><th>What changed</th><th class="text-right">Premium</th><th class="text-right">Taxes</th><th class="text-right">Total</th></tr></thead>
                    <tbody>@foreach($policy->transactions->sortByDesc('id') as $row)
                        <tr><td class="whitespace-nowrap">{{ $row->note_no }}<span class="block text-xs text-gray-600">{{ $row->type }}, {{ $row->booked_on->format('d M Y') }}</span></td><td>{{ $row->description }}<span class="block text-xs text-gray-600">From {{ $row->effective_from->format('d M Y') }}</span></td>
                        <td class="text-right tabular-nums">{{ number_format($row->premium) }}</td><td class="text-right tabular-nums">{{ number_format($row->total - $row->premium) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->total) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Money received</h2></div>
                <div class="overflow-x-auto"><table class="kade-table">
                    <thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="text-right">Amount</th><th></th></tr></thead>
                    <tbody>@forelse($policy->receipts->sortByDesc('id') as $row)
                        <tr class="{{ $row->reversed_at ? 'text-gray-500' : '' }}"><td><a href="{{ route('ins.receipts.show', $row) }}" class="font-medium hover:underline">{{ $row->receipt_no }}</a><span class="block text-xs text-gray-600">{{ $row->reference }}</span></td><td class="whitespace-nowrap">{{ $row->received_on->format('d M Y') }}</td><td>{{ str_replace('_', ' ', $row->method) }}</td><td class="text-right tabular-nums">{{ number_format($row->signedAmount()) }}</td>
                        <td class="text-right">@if($row->reversed_at)<span class="badge badge-gray">Reversed</span>@else @can('ins.books')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('reverse{{ $row->id }}')">Reverse</button>@endcan @endif</td></tr>
                    @empty<tr><td colspan="5"><x-empty icon="ph-money" title="Nothing received yet" /></td></tr>@endforelse</tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Claims</h2></div>
                <div class="divide-y divide-gray-100">@forelse($policy->claims->sortByDesc('id') as $claim)
                    <a href="{{ route('ins.claims.show', $claim) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="font-medium text-sm">{{ $claim->claim_no }}, {{ $claim->cause }}</span><span class="block text-xs text-gray-600">Lost on {{ $claim->loss_on->format('d M Y') }}, costs TZS {{ number_format($claim->incurred()) }}</span></span><span class="badge badge-{{ $claim->tone() }}">{{ $claim->status }}</span></a>
                @empty<p class="px-5 py-6 text-sm text-gray-600">None.</p>@endforelse</div>
            </section>
        @endunless

        @include('partials.documents', ['kind' => 'policy', 'owner' => $policy, 'types' => \App\Models\Insurance\Policy::DOCUMENTS, 'canAdd' => Gate::allows('ins.underwrite'), 'canDelete' => Gate::allows('ins.underwrite')])
    </div>

    <div class="space-y-4">
        <x-terms title="Cover" :items="array_filter([
            'Customer' => $policy->customer->name, 'Product' => $policy->product->name, 'From' => $policy->starts_on->format('d M Y'), 'To' => $policy->ends_on->format('d M Y'), 'Sold by' => $policy->intermediary?->name ?? 'The company', 'Branch' => $policy->branch?->name,
            'Quotation' => $quote ? null : $policy->quote_no, 'Renews' => $policy->renewedFrom?->policy_no, 'Renewed by' => $policy->renewal?->number(), 'Prepared by' => $policy->author?->name,
            'Decided by' => $policy->decider ? $policy->decider->name.', '.$policy->decided_at->format('d M Y') : null, 'Notes' => $policy->notes,
        ])" />
        <x-terms title="Premium" :items="['Premium' => number_format($charges['premium']), 'VAT '.Rating::percent($policy->vat_rate) => number_format($charges['vat']), 'Levy '.Rating::percent($policy->levy_rate) => number_format($charges['levy']), 'Stamp duty' => number_format($charges['stamp_duty']), 'Total' => 'TZS '.number_format($charges['total']), 'Commission '.Rating::percent($policy->commission_rate) => number_format($charges['commission'])]" />
        @unless($quote)
            <section class="card p-5">
                <h2 class="font-semibold mb-3">Payment plan</h2>
                @php $left = $policy->received(); @endphp
                <ul class="space-y-2 text-sm">@foreach($policy->instalmentPlan as $row)
                    @php $open = max(0, (float) $row->amount - max(0, $left)); $left -= (float) $row->amount; @endphp
                    <li class="flex justify-between gap-3"><span>{{ $row->due_on->format('d M Y') }}</span><span class="flex items-center gap-2 tabular-nums">{{ number_format($row->amount) }} <span class="badge {{ $open < 0.01 ? 'badge-green' : ($row->due_on->lt(today()) ? 'badge-red' : 'badge-gray') }}">{{ $open < 0.01 ? 'Paid' : ($open < (float) $row->amount ? 'Part paid' : ($row->due_on->lt(today()) ? 'Late' : 'Waiting')) }}</span></span></li>
                @endforeach</ul>
            </section>
        @endunless
        <section class="card p-5">
            <h2 class="font-semibold mb-3">Reinsurance</h2>
            <ul class="space-y-2 text-sm">
                @if($quote)
                    @foreach($plan['parts'] as $part)<li class="flex justify-between gap-3"><span>{{ $reinsurers[$part['reinsurer_id']] ?? '' }}<span class="block text-xs text-gray-600">{{ $part['kind'] }}</span></span><span class="font-semibold tabular-nums">{{ round($part['share'] * 100, 2) }}%</span></li>@endforeach
                    <li class="flex justify-between gap-3"><span>The company itself</span><span class="font-semibold tabular-nums">{{ round($plan['own'] * 100, 2) }}%</span></li>
                @else
                    @forelse($policy->transactions->flatMap->cessions->groupBy(fn ($row) => $row->reinsurer_id.'-'.$row->treaty_id) as $rows)
                        <li class="flex justify-between gap-3"><span>{{ $rows->first()->reinsurer->name }}<span class="block text-xs text-gray-600">{{ $rows->first()->treaty?->name ?? 'Facultative' }}, {{ round($rows->last()->share * 100, 2) }}%</span></span><span class="tabular-nums">{{ number_format($rows->sum('premium')) }}</span></li>
                    @empty<li class="text-gray-600">The company keeps the whole risk.</li>@endforelse
                @endif
            </ul>
        </section>
    </div>
</div>

@if($quote && $policy->status !== 'Declined')
    @can('ins.underwrite')
        <x-modal id="decline" icon="ph-x-circle" title="Decline quotation"><form method="POST" action="{{ route('ins.policies.decide', $policy) }}" class="space-y-4">@csrf<input type="hidden" name="decision" value="decline"><x-field label="Why" name="decline_note" required><x-form.textarea id="decline_note" name="note" rows="3" maxlength="500" required></x-form.textarea></x-field>@include('insurer._buttons', ['modal' => 'decline', 'label' => 'Decline'])</form></x-modal>
    @endcan
@endif
@unless($quote)
    @can('ins.cash')
        <x-modal id="receipt" icon="ph-money" :title="$balance >= 0 ? 'Receive premium' : 'Pay refund'"><form method="POST" action="{{ route('ins.receipts.store', $policy) }}" class="space-y-4">@csrf<input type="hidden" name="kind" value="{{ $balance >= 0 ? 'Receipt' : 'Refund' }}">
            <p class="text-sm">{{ $policy->customer->name }} {{ $balance >= 0 ? 'owes' : 'is owed' }} TZS {{ number_format(abs($balance), 2) }}{{ $overdue > 0 ? ', of which '.number_format($overdue, 2).' is late' : '' }}.</p>
            @include('insurer._money_fields', ['id' => 'rcp', 'amount' => $overdue > 0 ? $overdue : abs($balance)])
            @include('insurer._buttons', ['modal' => 'receipt', 'label' => $balance >= 0 ? 'Save receipt' : 'Save refund'])
        </form></x-modal>
    @endcan
    @can('ins.books')
        @foreach($policy->receipts->whereNull('reversed_at') as $row)
            <x-modal id="reverse{{ $row->id }}" icon="ph-arrow-u-up-left" title="Reverse {{ $row->receipt_no }}"><form method="POST" action="{{ route('ins.receipts.reverse', $row) }}" class="space-y-4">@csrf<p class="text-sm">TZS {{ number_format($row->amount) }} will be owed again. The receipt is kept and marked as reversed.</p><x-field label="Why" :name="'reason'.$row->id" required><x-form.input id="reason{{ $row->id }}" name="reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'reverse'.$row->id, 'label' => 'Reverse'])</form></x-modal>
        @endforeach
    @endcan
    @if($live)
        @can('ins.underwrite')
            <x-modal id="endorse" icon="ph-pencil-simple" title="Change cover" subtitle="Premium changes for the days left only" size="lg">
                <form method="POST" action="{{ route('ins.policies.endorse', $policy) }}" class="space-y-4" x-data="{ action: 'add', item: '', items: @js($activeItems->mapWithKeys(fn ($item) => [$item->id => ['sum' => (float) $item->sum_insured, 'rate' => (float) $item->rate]])), sum: '', rate: {{ (float) $policy->product->rate }}, pick() { const row = this.items[this.item]; if (row) { this.sum = row.sum; this.rate = row.rate; } } }">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-field label="What to do" name="e_action" required><x-form.select id="e_action" name="action" x-model="action" required><option value="add">Add an item</option><option value="change">Change a sum insured or rate</option><option value="remove">Remove an item</option></x-form.select></x-field>
                        <x-field label="From" name="e_date" required><x-form.input type="date" id="e_date" name="effective_on" min="{{ max($policy->starts_on, today()->subDays(30))->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
                        <div x-show="action !== 'add'" class="sm:col-span-2"><x-field label="Item" name="e_item" required><x-form.select id="e_item" name="item_id" x-model="item" @change="pick()" ::disabled="action === 'add'" ::required="action !== 'add'"><option value="">Choose</option>@foreach($activeItems as $item)<option value="{{ $item->id }}">{{ $item->description }} {{ $item->identifier }}, TZS {{ number_format($item->sum_insured) }}</option>@endforeach</x-form.select></x-field></div>
                        <div x-show="action === 'add'"><x-field :label="$itemNames[0]" name="e_description" required><x-form.input id="e_description" name="description" maxlength="255" ::disabled="action !== 'add'" ::required="action === 'add'" /></x-field></div>
                        <div x-show="action === 'add'"><x-field :label="$itemNames[1]" name="e_identifier"><x-form.input id="e_identifier" name="identifier" maxlength="120" ::disabled="action !== 'add'" /></x-field></div>
                        @if($isMotor)@foreach(['chassis' => ['Chassis number', 40], 'make' => ['Make', 60], 'model' => ['Model', 60], 'made_in' => ['Year made', 4]] as $field => [$label, $most])<div x-show="action === 'add'"><x-field :label="$label" name="e_{{ $field }}"><x-form.input id="e_{{ $field }}" name="{{ $field }}" maxlength="{{ $most }}" ::disabled="action !== 'add'" /></x-field></div>@endforeach @endif
                        <div x-show="action !== 'remove'"><x-field label="Sum insured (TZS)" name="e_sum" required><x-form.input type="number" id="e_sum" name="sum_insured" min="1" step="0.01" x-model="sum" ::disabled="action === 'remove'" ::required="action !== 'remove'" /></x-field></div>
                        <div x-show="action !== 'remove'"><x-field label="Rate (%)" name="e_rate" required><x-form.input type="number" id="e_rate" name="rate" min="0.0001" max="100" step="0.0001" x-model="rate" ::disabled="action === 'remove'" ::required="action !== 'remove'" /></x-field></div>
                        <div class="sm:col-span-2"><x-field label="Note" name="e_note"><x-form.input id="e_note" name="note" maxlength="300" /></x-field></div>
                    </div>
                    @include('insurer._buttons', ['modal' => 'endorse', 'label' => 'Save change'])
                </form>
            </x-modal>
            <x-modal id="cancelPolicy" icon="ph-prohibit" title="Cancel policy"><form method="POST" action="{{ route('ins.policies.cancel', $policy) }}" class="space-y-4">@csrf
                <x-field label="Cover ends at the start of" name="x_date" required><x-form.input type="date" id="x_date" name="cancelled_on" min="{{ max($policy->starts_on, today()->subDays(30))->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
                <x-field label="Premium for the days left" name="x_refund" required><x-form.select id="x_refund" name="refund"><option value="1">Give it back</option><option value="0" @selected($policy->claims->where('status', '!=', 'Rejected')->isNotEmpty())>Keep it</option></x-form.select></x-field>
                <x-field label="Why" name="x_reason" required><x-form.input id="x_reason" name="reason" maxlength="500" required /></x-field>
                <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('cancelPolicy')">Keep policy</button><button type="submit" class="kade-btn kade-btn-primary">Cancel policy</button></div>
            </form></x-modal>
        @endcan
    @endif
@endunless
@if($isMotor)@can('ins.underwrite')
    @foreach($activeItems as $item)
        <x-modal id="vehicle{{ $item->id }}" icon="ph-car" title="Vehicle papers" subtitle="{{ $item->identifier ?? $item->description }}"><form method="POST" action="{{ route('ins.policies.vehicle', [$policy, $item]) }}" class="space-y-4">@csrf @method('PUT')
            <div class="grid sm:grid-cols-2 gap-4">@foreach(['chassis' => ['Chassis number', 40], 'make' => ['Make', 60], 'model' => ['Model', 60], 'made_in' => ['Year made', 4], 'sticker_no' => ['Sticker number', 60], 'cover_note_no' => ['Cover note number', 60]] as $field => [$label, $most])<x-field :label="$label" name="v{{ $item->id }}_{{ $field }}"><x-form.input id="v{{ $item->id }}_{{ $field }}" name="{{ $field }}" maxlength="{{ $most }}" value="{{ $item->{$field} }}" /></x-field>@endforeach</div>
            @include('insurer._buttons', ['modal' => 'vehicle'.$item->id, 'label' => 'Save'])</form></x-modal>
    @endforeach
@endcan @endif
@endsection
