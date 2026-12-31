{{-- What a loan of goods gives: the items, who pays for them, and whether they arrived. --}}
@php
    $worth = $loan->goods->sum(fn ($good) => $good->total());
    $waiting = $loan->goods->whereNull('delivered_on');
    $net = (float) ($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount) - $loan->deductions();
    $me = auth()->user();
@endphp
<div class="mb-4"><x-section icon="ph-package" title="Goods" :subtitle="'From '.$loan->vendor?->name">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" data-look="pdf" data-look-url="{{ route('loans.goods.note', $loan) }}" data-look-name="Delivery note {{ $loan->loan_no }}"><i class="ph ph-eye"></i> Delivery note</button>
        @if($isOpen && $waiting->isNotEmpty() && $me->can('loans.follow_up') && $loan->disbursed_by !== $me->id)<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('goodsArrived')"><i class="ph ph-check"></i> They arrived</button>@endif</x-slot:actions>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap" data-plain><table class="kade-table"><thead><tr><th data-mark="ph-package">Item</th><th class="text-right">Number</th><th class="text-right">Price each</th><th class="text-right">Total (TZS)</th><th>With the borrower</th><th></th></tr></thead><tbody>
        @foreach($loan->goods as $good)<tr><td>{{ $good->description }}@if($good->serial_no)<span class="block text-xs text-gray-600">{{ $good->serial_no }}</span>@endif</td><td class="text-right tabular-nums">{{ $good->quantity }}</td><td class="text-right tabular-nums">{{ number_format($good->unit_price) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($good->total()) }}</td>
            <td>@if($good->delivered_on)<span class="badge badge-green">{{ $good->delivered_on->format('d M Y') }}</span><span class="block text-xs text-gray-600">{{ $good->received_by }}, seen by {{ $good->deliverer?->name }}</span>@else<span class="badge badge-{{ $isOpen ? 'amber' : 'gray' }}">Not yet</span>@endif</td>
            <td class="text-right">@if($good->collateral?->status === 'Active')<span class="badge badge-blue">Held as collateral</span>@elseif(in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true) && $me->can('loans.apply'))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#holdGood form').action = @js(route('loans.goods.hold', $good)); openModal('holdGood')">Hold as collateral</button>@endif
                @if($good->delivered_on && $good->collateral?->status !== 'Active' && $me->can('loans.reverse'))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#goodBack form').action = @js(route('loans.goods.back', $good)); openModal('goodBack')">Not delivered</button>@endif</td></tr>@endforeach
    </tbody></table></div>
    <div class="grid sm:grid-cols-3 gap-4 pt-4 text-sm">
        <p><span class="block text-gray-600">All goods</span><strong class="tabular-nums">TZS {{ number_format($worth) }}</strong></p>
        <p><span class="block text-gray-600">We pay the seller</span><strong class="tabular-nums">TZS {{ number_format($net) }}</strong></p>
        <p><span class="block text-gray-600">The borrower pays the seller</span><strong class="tabular-nums">TZS {{ number_format(max(0, $worth - $net)) }}</strong></p>
    </div>
</x-section></div>
<x-modal id="goodsArrived" size="lg" icon="ph-truck" title="The goods arrived" subtitle="Say so only after you saw them or asked the borrower"><form method="POST" action="{{ route('loans.goods.deliver', $loan) }}" enctype="multipart/form-data" class="space-y-4">@csrf
    <div class="space-y-2">@foreach($waiting as $good)<label class="reg-option"><input type="checkbox" name="goods[]" value="{{ $good->id }}" checked> <span>{{ $good->quantity }} × {{ $good->description }}</span></label>@endforeach</div>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Date" name="delivered_on" required><x-form.input type="date" id="delivered_on" name="delivered_on" max="{{ today()->toDateString() }}" value="{{ old('delivered_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Received by" name="received_by" required><x-form.input id="received_by" name="received_by" maxlength="255" value="{{ old('received_by', $loan->client?->full_name) }}" required /></x-field></div>
    <x-field label="Note" name="delivery_note"><x-form.input id="delivery_note" name="delivery_note" maxlength="255" value="{{ old('delivery_note') }}" placeholder="Seen at the shop" /></x-field>
    <x-paper-drop name="photos[]" label="Photos of the goods, or the signed delivery note" />
    @include('insurer._buttons', ['modal' => 'goodsArrived', 'label' => 'Confirm'])</form></x-modal>
<x-modal id="holdGood" icon="ph-shield-check" title="Hold as collateral" subtitle="It stands behind the loan at the price that was paid"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Type" name="hold_type" required><x-form.select id="hold_type" name="collateral_type_id" required>@foreach($collateralTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</x-form.select></x-field>@include('insurer._buttons', ['modal' => 'holdGood', 'label' => 'Hold it'])</form></x-modal>
<x-modal id="goodBack" icon="ph-arrow-counter-clockwise" title="Not with the borrower" subtitle="It was confirmed by mistake, or went back to the seller"><form method="POST" action="" class="space-y-4">@csrf<x-field label="Reason" name="back_reason" required><x-form.input id="back_reason" name="reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'goodBack', 'label' => 'Save'])</form></x-modal>
