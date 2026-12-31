{{-- What stands behind the loan: collateral, savings held, and people. --}}
@php
    $mayAdd = in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true) && auth()->user()->can('loans.apply');
    $gone = $loan->collaterals->where('status', '!=', 'Active');
@endphp
<div class="grid lg:grid-cols-2 gap-4 items-start">
    <x-section icon="ph-warehouse" title="Collateral" subtitle="{{ $loan->product?->requires_collateral ? 'Required before approval' : 'Items securing this loan' }}">
        @if($coverNeeded > 0)
            <div class="border-y border-[#EDF0F9] py-3 mb-2 text-sm">
                <div class="flex justify-between gap-4"><span>Counts for</span><strong class="tabular-nums whitespace-nowrap">TZS {{ number_format($covered) }}</strong></div>
                <div class="flex justify-between gap-4"><span>Needed ({{ (float) $loan->min_cover }}% of the principal)</span><strong class="tabular-nums whitespace-nowrap">TZS {{ number_format($coverNeeded) }}</strong></div>
                @if($shortfall)<p class="mt-2 text-red-700 font-medium">TZS {{ number_format($shortfall->amount) }} is missing. To be made good by {{ $shortfall->cure_by->format('d M Y') }}.</p>@endif
            </div>
        @endif
        @forelse($held as $item)
            <div class="py-3 border-b border-gray-100 last:border-0">
                <div class="flex justify-between items-start gap-3">
                    <div class="min-w-0"><p class="text-sm font-semibold">{{ $item->type?->name }}, TZS {{ number_format($item->value) }}</p><p class="text-sm text-gray-600">{{ $item->label() }}{{ $item->document_ref ? ', '.$item->document_ref : '' }}</p>
                        <p class="text-xs text-gray-600 mt-1">Valued {{ ($item->valuation_date ?? $item->created_at)?->format('d M Y') }}{{ $cover->share($item) < 100 ? ', counts for '.$cover->share($item).'%' : '' }}{{ $item->securedLoans()->count() > 1 ? ', secures '.$item->securedLoans()->pluck('loan_no')->implode(' and ') : '' }}</p></div>
                    <span class="flex items-center gap-1.5 shrink-0">@if($cover->isOutdated($item))<span class="badge badge-red">Value too old</span>@else<span class="badge badge-green">Held</span>@endif <x-record-actions kind="collateral" :record="$item" /></span>
                </div>
                @if($item->documents->isNotEmpty())<div class="flex flex-wrap gap-2 mt-2">@foreach($item->documents->take(6) as $document)<button type="button" class="paper-thumb" data-look="{{ $document->look() }}" data-look-url="{{ route('documents.show', $document) }}" data-look-name="{{ $document->type }}, {{ $item->description }}" aria-label="Look at {{ $document->type }}">@if($document->look() === 'image')<img src="{{ route('documents.thumb', $document) }}" alt="" loading="lazy">@else<i class="ph ph-file-pdf"></i>@endif</button>@endforeach</div>@endif
                <div class="flex flex-wrap gap-2 mt-2">
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('itemPapers{{ $item->id }}')"><i class="ph ph-camera"></i> Photos and papers</button>
                    @if(auth()->user()->can('loans.approve') && ! $item->security_id)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#revalue form').action = @js(route('loans.collaterals.revalue', $item)); openModal('revalue')">New value</button>@endif
                    @if(auth()->user()->can('loans.approve') && $item->quantity && (float) $loan->min_cover > 0)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#release form').action = @js(route('loans.collaterals.release', $item)); document.getElementById('r_quantity').value = document.getElementById('r_quantity').max = @js($item->quantity); openModal('release')">Release</button>
                    @elseif(auth()->user()->can('loans.approve') && ! $cover->whyNotRelease($item))<form method="POST" action="{{ route('loans.collaterals.release', $item) }}" data-confirm="Give this item back to the borrower?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Release</button></form>@endif
                    @if(auth()->user()->can('loans.writeoff') && ! $cover->whyNotSell($item, $loan))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#sell form').action = @js(route('loans.collaterals.sell', [$loan, $item])); const units = document.getElementById('s_quantity'); units.value = units.max = @js($item->quantity ?? ''); units.disabled = ! units.max; units.closest('[data-units]').hidden = ! units.max; openModal('sell')">Sell</button>@endif
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-600 py-1">Nothing is held.</p>
        @endforelse
        @foreach($gone as $item)
            <div class="py-2.5 flex justify-between gap-3 text-sm"><span class="text-gray-600">{{ $item->type?->name }}, {{ $item->label() }}</span><span class="badge badge-gray shrink-0">{{ $item->status }}</span></div>
        @endforeach
        @foreach($loan->collateralSales as $sale)
            <div class="py-3 border-t border-gray-100 text-sm flex justify-between items-start gap-3"><div><p class="font-semibold">Sold for TZS {{ number_format($sale->price) }} on {{ $sale->sold_on->format('d M Y') }}</p><p class="text-gray-600">Costs {{ number_format($sale->costs) }}, to the loan {{ number_format($sale->to_loan) }}, to the borrower {{ number_format($sale->surplus) }}</p></div>
                @if($sale->reversed_at)<span class="badge badge-red shrink-0">Reversed</span>@else @can('loans.reverse')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs shrink-0" onclick="document.querySelector('#undoSale form').action = @js(route('loans.collateral_sales.reverse', $sale)); openModal('undoSale')">Reverse</button>@endcan @endif</div>
        @endforeach
        @if($mayAdd)
            <div class="flex flex-wrap gap-2 mt-3"><button type="button" onclick="openModal('collateralModal')" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-plus"></i> Add collateral</button>
                @if($securities->isNotEmpty())<button type="button" onclick="openModal('pledge')" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-chart-line"></i> Shares or bonds</button>@endif
                @if($otherItems->isNotEmpty())<button type="button" onclick="openModal('shareItem')" class="kade-btn kade-btn-outline kade-btn-sm">Use an item of another loan</button>@endif</div>
        @endif
    </x-section>

    <div class="space-y-4">
        <x-section icon="ph-piggy-bank" title="Savings held" subtitle="They stay in the account, and less is held as the loan is repaid">
            @forelse($loan->guarantees as $guarantee)
                @php $left = $guarantee->left(); $may = $left > 0 ? app(\App\Services\Guarantees::class)->mayTake($guarantee) : 0; @endphp
                <div class="py-3 border-b border-gray-100 last:border-0 text-sm flex justify-between items-start gap-3">
                    <div><p class="font-semibold">{{ $guarantee->owner()?->full_name }}@if($guarantee->owner()?->id === $loan->client_id) <span class="font-normal text-gray-600">the borrower</span>@endif</p><p class="text-gray-600">{{ $guarantee->deposit ? 'Fixed deposit ' : '' }}{{ $guarantee->place() }}, TZS {{ number_format($left) }} held of {{ number_format($guarantee->amount) }}{{ $guarantee->taken() > 0 ? ', '.number_format($guarantee->taken()).' paid the loan' : '' }}</p></div>
                    <span class="flex flex-wrap justify-end gap-2 shrink-0">
                        @if($left <= 0)<span class="badge badge-gray">Released</span>@else
                            @if($may > 0 && auth()->user()->can('loans.writeoff'))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.querySelector('#take form').action = @js(route('loans.guarantees.take', $guarantee)); document.getElementById('take_amount').value = document.getElementById('take_amount').max = {{ $may }}; openModal('take')">Pay the loan</button>@endif
                            @can('loans.approve')<form method="POST" action="{{ route('loans.guarantees.release', $guarantee) }}" data-confirm="Free these savings?">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Release</button></form>@endcan
                        @endif
                    </span>
                </div>
            @empty
                <p class="text-sm text-gray-600">No savings are held{{ (float) $loan->product?->guaranteed_pct > 0 ? '. This product needs '.(float) $loan->product->guaranteed_pct.'% of the loan' : '' }}.</p>
            @endforelse
            @if($mayAdd && ($savers->isNotEmpty() || $heldDeposits->isNotEmpty()))<button type="button" onclick="openModal('holdSavings')" class="kade-btn kade-btn-outline kade-btn-sm mt-3"><i class="ph ph-plus"></i> Hold savings</button>@endif
        </x-section>
        @if($people->isNotEmpty() || $loan->coBorrowers->isNotEmpty())
        @php $mayJoin = $people->isNotEmpty() && auth()->user()->can('loans.apply'); @endphp
        <x-section icon="ph-users" title="Borrowing together" subtitle="Each of them owes the whole loan">
            @forelse($loan->coBorrowers as $person)
                <div class="py-3 border-b border-gray-100 last:border-0 text-sm flex justify-between items-start gap-3"><div><a class="font-semibold hover:underline" href="{{ route('clients.show', $person) }}">{{ $person->full_name }}</a>@if($person->pivot->relationship) <span class="text-gray-600">{{ $person->pivot->relationship }}</span>@endif<p class="text-gray-600">{{ $person->phone }}{{ (float) $person->monthly_income ? ', TZS '.number_format($person->monthly_income).' a month' : '' }}</p></div>
                    @if($mayJoin)<form method="POST" action="{{ route('loans.co_borrowers.destroy', [$loan, $person]) }}" data-confirm="Take {{ $person->full_name }} off this loan?">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Remove</button></form>@endif</div>
            @empty<p class="text-sm text-gray-600">Only {{ $loan->client?->full_name }}.</p>@endforelse
            @if($mayJoin)<button type="button" onclick="openModal('coBorrower')" class="kade-btn kade-btn-outline kade-btn-sm mt-3"><i class="ph ph-plus"></i> Add a person</button>@endif
        </x-section>
        @endif
        <x-section icon="ph-handshake" title="Guarantors">
            @forelse(array_filter([$loan->guarantor1, $loan->guarantor2]) as $guarantor)
                <div class="py-3 border-b border-gray-100 last:border-0 text-sm">
                    <div class="flex items-start justify-between gap-3"><div class="flex items-start gap-3 min-w-0"><x-avatar :of="$guarantor" /><div class="min-w-0">
                    <p class="font-semibold">{{ $guarantor->full_name }}@if($guarantor->relationship) <span class="font-normal text-gray-600">{{ $guarantor->relationship }}</span>@endif</p>
                    <p class="text-gray-700">{{ implode(', ', array_filter([$guarantor->phone, $guarantor->address])) }}</p>
                    <p class="text-gray-700">{{ implode(', ', array_filter([$guarantor->occupation, $guarantor->employer, $guarantor->monthly_income ? 'TZS '.number_format($guarantor->monthly_income).' a month' : null, trim($guarantor->id_type.' '.$guarantor->id_number)])) }}</p>
                    </div></div><button type="button" class="kade-btn kade-btn-outline kade-btn-xs shrink-0" onclick="openModal('guarantorPapers{{ $guarantor->id }}')"><i class="ph ph-folder-open"></i> Papers ({{ $guarantor->documents->count() }})</button></div>
                </div>
            @empty
                <p class="text-sm text-gray-600">No guarantors.</p>
            @endforelse
        </x-section>
    </div>
</div>
