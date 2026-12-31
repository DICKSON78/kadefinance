@extends('layouts.app')
@section('title', 'Member shares - FedhaDesk')
@section('content')
@php $canSetup = auth()->user()->can('shares.setup'); $selling = $products->where('is_active', true); @endphp
<x-page-head title="Member shares" subtitle="Who owns the institution, and how much of it"><x-slot:actions>
    <a href="{{ route('savings.shares', ['export' => 'csv'] + request()->only('product')) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> Register</a>
    @if($canSetup)<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('newProduct')"><i class="ph ph-plus"></i> New kind of share</button>@endif
    @if($selling->isNotEmpty())@can('savings.transact')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('buy')"><i class="ph ph-shopping-cart"></i> Sell shares</button>@endcan @endif
</x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-users-three" label="Members with shares" :value="number_format($products->sum('accounts_count'))" hint2="They own at least one" />
    <x-stat-card icon="ph-chart-pie-slice" label="Shares held" :value="number_format($products->sum('accounts_sum_shares'))" hint2="Of all kinds" />
    <x-stat-card icon="ph-coins" label="Paid in" :value="'TZS '.number_format($products->sum('accounts_sum_paid_in'))" hint2="What members paid" />
    <x-stat-card icon="ph-chart-line-up" label="Worth today" :value="'TZS '.number_format($products->sum(fn ($product) => $product->accounts_sum_shares * ($product->priceOn(today()) ?? 0)))" hint2="At the latest prices" />
</div>
<div class="grid lg:grid-cols-2 gap-4 mb-6">
    @foreach($products as $product)
        @php $price = $product->priceOn(today()); $next = $product->prices->filter(fn ($row) => $row->starts_on->isFuture())->sortBy('starts_on')->first(); $sold = (int) $product->accounts_sum_shares; @endphp
        <section class="card p-5"><div class="flex items-start justify-between gap-3"><h2 class="font-semibold">{{ $product->name }} @unless($product->is_active)<span class="badge badge-gray">Not sold</span>@endunless</h2>
            @if($canSetup)<div class="flex gap-2"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('price{{ $product->id }}')">New price</button><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('product{{ $product->id }}')">Edit</button></div>@endif</div>
            <dl class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm my-4"><div><dt class="text-gray-600">One share</dt><dd class="font-medium">{{ $price === null ? 'No price' : 'TZS '.number_format($price) }}</dd></div><div><dt class="text-gray-600">Sold</dt><dd class="font-medium">{{ number_format($sold) }}</dd></div><div><dt class="text-gray-600">Left</dt><dd class="font-medium">{{ number_format($product->total_shares - $sold) }}</dd></div></dl>
            <div class="progress"><div class="progress-fill" style="width:{{ min(100, round($sold / $product->total_shares * 100)) }}%;background:#6E72A8"></div></div>
            @if($next)<p class="text-sm text-gray-600 mt-3">TZS {{ number_format($next->price) }} from {{ $next->starts_on->format('d M Y') }}</p>@endif
        </section>
    @endforeach
</div>
<section class="card"><x-list-tools :rows="$accounts" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Account</th><th>Member</th><th>Shares of</th><th class="text-right">Shares</th><th class="text-right">Part</th><th class="text-right">Paid in</th><th class="text-right">Worth today</th></tr></thead><tbody>
    @forelse($accounts as $account)
        @php $all = (int) $products->firstWhere('id', $account->share_product_id)?->accounts_sum_shares; $price = $account->product->priceOn(today()); @endphp
        <tr><td><a class="font-medium hover:underline" href="{{ route('savings.shares.show', $account) }}">{{ $account->account_no }}</a></td><td><x-person :of="$account->client" /></td><td>{{ $account->product->name }}</td><td class="text-right tabular-nums">{{ number_format($account->shares) }}</td><td class="text-right tabular-nums">{{ $all ? number_format($account->shares / $all * 100, 2) : '0.00' }}%</td><td class="text-right tabular-nums">{{ number_format($account->paid_in) }}</td><td class="text-right tabular-nums">{{ $price === null ? '—' : number_format($account->shares * $price) }}</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-chart-pie-slice" title="No member has shares" :subtitle="$products->isEmpty() ? 'Add a kind of share with its price first.' : 'Sell the first shares to a member.'" /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $accounts->links() }}</div>
@if($canSetup)
    <x-modal id="newProduct" icon="ph-chart-pie-slice" title="New kind of share" size="lg"><form method="POST" action="{{ route('savings.shares.products.store') }}" class="space-y-4">@csrf @include('savings.shares._product_fields', ['product' => null]) @include('insurer._buttons', ['modal' => 'newProduct', 'label' => 'Save'])</form></x-modal>
    @foreach($products as $product)
        <x-modal id="product{{ $product->id }}" icon="ph-chart-pie-slice" title="{{ $product->name }}" size="lg"><form method="POST" action="{{ route('savings.shares.products.update', $product) }}" class="space-y-4">@csrf @method('PUT') @include('savings.shares._product_fields')<label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_active" value="1" @checked($product->is_active)> Still sold</label>@include('insurer._buttons', ['modal' => 'product'.$product->id, 'label' => 'Save'])</form></x-modal>
        <x-modal id="price{{ $product->id }}" icon="ph-tag" title="New price" subtitle="{{ $product->name }}"><form method="POST" action="{{ route('savings.shares.products.price', $product) }}" class="space-y-4">@csrf
            <x-field label="From" :name="'from_'.$product->id" required><x-form.input type="date" :id="'from_'.$product->id" name="starts_on" min="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
            <x-field label="Price of one share (TZS)" :name="'price_'.$product->id" required><x-form.input type="number" :id="'price_'.$product->id" name="price" min="1" step="any" required /></x-field>@include('insurer._buttons', ['modal' => 'price'.$product->id, 'label' => 'Save'])</form></x-modal>
    @endforeach
@endif
@if($selling->isNotEmpty())@can('savings.transact')
    <x-modal id="buy" icon="ph-shopping-cart" title="Sell shares to a member"><form method="POST" action="{{ route('savings.shares.buy') }}" class="space-y-4"
        x-data="{ kinds: @js($selling->mapWithKeys(fn ($product) => [$product->id => ['price' => $product->priceOn(today()), 'fee' => $product->buy_fee_pct]])), owned: @js($savings->map(fn ($rows) => $rows->map(fn ($row) => ['id' => $row->id, 'name' => $row->account_no.', TZS '.number_format($row->balance)])->values())), kind: @js((string) old('share_product_id', $selling->first()->id)), client: @js((string) old('client_id', request('client'))), shares: @js((int) old('shares', 0)) || '', pays: @js(old('payment_method', 'Cash')), get total() { const kind = this.kinds[this.kind]; const amount = kind.price * (Number(this.shares) || 0); return amount + Math.round(amount * kind.fee / 100) } }">@csrf
        <x-field label="Member" name="client_id" required><select id="client_id" name="client_id" x-model="client" class="kade-input" required><option value="">Choose</option>@foreach($clients as $client)<option value="{{ $client->id }}">{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</select></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Shares of" name="share_product_id" required><select id="share_product_id" name="share_product_id" x-model="kind" class="kade-input">@foreach($selling as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></x-field>
            <x-field label="How many" name="shares" required><input type="number" id="shares" name="shares" min="1" x-model="shares" class="kade-input" required></x-field>
            <x-field label="Date" name="moved_on" required><x-form.input type="date" id="moved_on" name="moved_on" max="{{ today()->toDateString() }}" value="{{ old('moved_on', today()->toDateString()) }}" required /></x-field>
            <x-field label="Paid with" name="payment_method" required><select id="payment_method" name="payment_method" x-model="pays" class="kade-input">@foreach(\App\Http\Controllers\ShareController::METHODS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></x-field>
        </div>
        <x-field label="Savings account" name="savings_account_id" hint="Dividends go here too"><select id="savings_account_id" name="savings_account_id" class="kade-input" :required="pays === 'Savings'"><option value="">None</option><template x-for="account in owned[client] ?? []" :key="account.id"><option :value="account.id" x-text="account.name"></option></template></select></x-field>
        <p class="text-sm">To pay at the price of today: <strong>TZS <span x-text="total.toLocaleString()"></span></strong></p>
        @include('insurer._buttons', ['modal' => 'buy', 'label' => 'Save'])</form></x-modal>
@endcan @endif
@endsection
