@extends('layouts.app')

@section('title', 'Office assets - FedhaDesk')

@section('content')
@php
    use App\Models\FixedAsset;
    use App\Support\Money;
    $blank = ['url' => route('accounting.assets.store'), 'id' => '', 'asset_no' => '', 'name' => '', 'category' => 'Furniture', 'serial_no' => '', 'branch_id' => '', 'employee_id' => '', 'location' => ''];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<div x-data="{ asset: @js($blank), paid: 'Cash', edit(row) { this.asset = { ...@js($blank), ...row }; openModal('assetForm'); }, sell(row) { this.asset = row; openModal('assetDispose'); } }">
    <x-page-head title="Office assets" subtitle="Property of the office, who holds it and what it is still worth">
        <x-slot:actions>
            <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('depreciate')"><i class="ph ph-trend-down"></i> Post depreciation</button>
            <button type="button" class="kade-btn kade-btn-primary" @click="edit({})"><i class="ph ph-plus"></i> Add asset</button>
        </x-slot:actions>
    </x-page-head>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-desktop-tower" label="In use" :value="number_format($totals['count'])" hint2="In use by the office" />
        <x-stat-card icon="ph-money" label="Cost" :value="Money::short($totals['cost'])" hint2="What they were bought for" />
        <x-stat-card icon="ph-trend-down" label="Written off" :value="Money::short($totals['written_off'])" :hint2="$due > 0 ? Money::short($due).' not posted yet' : 'All posted in the books'" />
        <x-stat-card icon="ph-scales" label="Worth now" :value="Money::short($totals['value'])" :hint2="\App\Support\Money::share($totals['value'], $totals['cost'], 'of the cost')" />
    </div>

    @include('accounting._by_themselves')
    <section class="card">
        <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto] gap-3 border-b border-gray-100">
            <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Name, number or serial number" aria-label="Search" />
            <x-form.select name="status" aria-label="Status">@foreach(['In use' => 'In use', 'Disposed' => 'Sold or thrown away', 'Cancelled' => 'Registered by mistake', 'all' => 'All'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</x-form.select>
            <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
        </form>
        <x-list-tools :rows="$assets" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Asset</th><th>Category</th><th>Held by</th><th>Bought</th><th class="text-right">Cost</th><th class="text-right">Written off</th><th class="text-right">Worth now</th><th></th></tr></thead>
                <tbody>
                    @forelse($assets as $asset)
                        <tr>
                            <td><span class="font-medium">{{ $asset->name }}</span><span class="block text-xs text-gray-600">{{ $asset->asset_no }}{{ $asset->serial_no ? ', '.$asset->serial_no : '' }}</span></td>
                            <td>{{ $asset->category }}</td>
                            <td>@if($asset->employee)<x-person :of="$asset->employee" :sub="$asset->branch?->name" />@else{{ $asset->location ?? '—' }}<span class="block text-xs text-gray-600">{{ $asset->branch?->name }}</span>@endif</td>
                            <td>{{ $asset->purchased_on->format('d M Y') }}</td>
                            <td class="text-right tabular-nums">{{ number_format($asset->cost) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($asset->accumulated()) }}</td>
                            @if($asset->status === 'In use')
                                <td class="text-right tabular-nums font-semibold">{{ number_format($asset->bookValue()) }}</td>
                                <td><div class="flex justify-end gap-1.5">
                                    <button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $asset->name }}" @click="edit(@js(['url' => route('accounting.assets.update', $asset)] + array_map('strval', $asset->only(['id', 'asset_no', 'name', 'category', 'serial_no', 'branch_id', 'employee_id', 'location']))))"><i class="ph ph-pencil-simple"></i></button>
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="sell(@js(['url' => route('accounting.assets.dispose', $asset), 'name' => $asset->name, 'value' => $asset->bookValue()]))">Dispose</button>
                                    <button type="button" class="kade-icon-btn kade-icon-btn-red" title="Registered by mistake" aria-label="Take back {{ $asset->name }}" onclick="askReason('cancelAsset', @js(route('accounting.assets.cancel', $asset)), @js($asset->name))"><i class="ph ph-arrow-counter-clockwise"></i></button>
                                </div></td>
                            @else
                                <td colspan="2"><span class="badge badge-gray">{{ $asset->status === 'Cancelled' ? 'Taken back' : 'Out' }} {{ $asset->disposed_on?->format('d M Y') }}</span><span class="block text-xs text-gray-600">{{ $asset->disposal_note }}{{ $asset->status === 'Cancelled' ? '' : ', TZS '.number_format($asset->disposal_proceeds) }}</span></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-empty icon="ph-desktop-tower" title="No assets here" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($assets->hasPages())<div class="p-4">{{ $assets->links() }}</div>@endif
    </section>

    <x-modal id="assetForm" icon="ph-desktop-tower" title="Asset" size="lg">
        <form method="POST" :action="asset.url" class="space-y-4">
            @csrf
            <template x-if="asset.id"><input type="hidden" name="_method" value="PUT"></template>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><label class="form-label" for="f_name">Name <span class="req">*</span></label><x-form.input id="f_name" name="name" x-model="asset.name" placeholder="Dell laptop" required /></div>
                <div><label class="form-label" for="f_category">Category <span class="req">*</span></label><x-form.select id="f_category" name="category" x-model="asset.category" required>@foreach(FixedAsset::CATEGORIES as $category)<option>{{ $category }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="f_no">Asset number</label><x-form.input id="f_no" name="asset_no" x-model="asset.asset_no" placeholder="Given automatically when blank" /></div>
                <div><label class="form-label" for="f_serial">Serial or registration number</label><x-form.input id="f_serial" name="serial_no" x-model="asset.serial_no" /></div>
                <div><label class="form-label" for="f_branch">Branch</label><x-form.select id="f_branch" name="branch_id" x-model="asset.branch_id"><option value="">None</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="f_staff">Held by</label><x-form.select id="f_staff" name="employee_id" x-model="asset.employee_id"><option value="">Nobody in particular</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="f_location">Where it is</label><x-form.input id="f_location" name="location" x-model="asset.location" /></div>
            </div>
            <template x-if="! asset.id">
                <div class="grid sm:grid-cols-2 gap-4 pt-4 border-t border-gray-100">
                    <div><label class="form-label" for="f_cost">Cost (TZS) <span class="req">*</span></label><x-form.input type="number" id="f_cost" name="cost" min="1" step="0.01" required /></div>
                    <div><label class="form-label" for="f_residual">Worth at the end of its life (TZS)</label><x-form.input type="number" id="f_residual" name="residual_value" min="0" step="0.01" value="0" /></div>
                    <div><label class="form-label" for="f_date">Bought on <span class="req">*</span></label><x-form.input type="date" id="f_date" name="purchased_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
                    <div><label class="form-label" for="f_life">Useful life (months) <span class="req">*</span></label><x-form.input type="number" id="f_life" name="life_months" min="1" max="600" value="36" required /></div>
                    <div><label class="form-label" for="f_paid">Paid from <span class="req">*</span></label><x-form.select id="f_paid" name="payment_method" x-model="paid" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Books">Already in the books</option></x-form.select></div>
                    <div x-show="paid === 'Books'"><label class="form-label" for="f_opening">Already written off (TZS)</label><x-form.input type="number" id="f_opening" name="opening_depreciation" min="0" step="0.01" /></div>
                </div>
            </template>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('assetForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save asset</button></div>
        </form>
    </x-modal>

    <x-modal id="assetDispose" icon="ph-sign-out" title="Dispose of asset">
        <form method="POST" :action="asset.url" class="space-y-4">
            @csrf
            <p class="text-sm"><strong x-text="asset.name"></strong> stands at TZS <span x-text="Number(asset.value ?? 0).toLocaleString()"></span>. Depreciation of the months before is posted first, and the difference from the price goes to gain or loss.</p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div><label class="form-label" for="d_date">Date <span class="req">*</span></label><x-form.input type="date" id="d_date" name="disposed_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
                <div><label class="form-label" for="d_amount">Received (TZS) <span class="req">*</span></label><x-form.input type="number" id="d_amount" name="disposal_proceeds" min="0" step="0.01" value="0" required /></div>
                <div><label class="form-label" for="d_method">Received in <span class="req">*</span></label><x-form.select id="d_method" name="disposal_method" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
                <div><label class="form-label" for="d_note">Reason <span class="req">*</span></label><x-form.input id="d_note" name="disposal_note" maxlength="255" placeholder="Sold, broken, stolen" required /></div>
            </div>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('assetDispose')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Dispose</button></div>
        </form>
    </x-modal>
</div>

<x-reason-form id="cancelAsset" title="Registered by mistake" subtitle="The purchase and its depreciation are taken out of the books" label="Take it back" />
<x-modal id="depreciate" icon="ph-trend-down" title="Post depreciation">
    <form method="POST" action="{{ route('accounting.assets.depreciate') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="dep_month">Up to and including <span class="req">*</span></label><x-form.input type="month" id="dep_month" name="month" max="{{ today()->format('Y-m') }}" value="{{ today()->format('Y-m') }}" required /></div>
        <p class="text-sm text-gray-600">Months that were missed are posted too. A month is never charged twice.</p>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('depreciate')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Post</button></div>
    </form>
</x-modal>
@endsection
