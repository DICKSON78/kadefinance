@extends('layouts.app')

@section('title', 'Post Interest - FedhaDesk')

@section('content')
<x-page-head icon="ph-calculator" title="Post Interest" subtitle="Post savings interest for selected products">
    <x-slot:actions>
        @can('savings.view')
        <a href="{{ route('savings.dashboard') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Dashboard</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-piggy-bank" label="Owed on savings" value="TZS {{ number_format($owed['savings']) }}" hint2="Since the last posting" />
    <x-stat-card icon="ph-lock-simple" label="Owed on fixed deposits" value="TZS {{ number_format($owed['fixed']) }}" hint2="Earned, not given yet" />
    <x-stat-card icon="ph-repeat" label="Owed on recurring deposits" value="TZS {{ number_format($owed['recurring']) }}" hint2="Earned, not given yet" />
    <x-stat-card icon="ph-books" label="In the books" :value="$isCounted ? 'Every night' : 'When given'" :hint2="$isCounted ? 'A cost on the day it is earned' : 'A cost on the day it is posted'" />
</div>

<section class="card mb-4 p-5"><form method="POST" action="{{ route('savings.interest.cost') }}" class="flex flex-wrap items-end gap-4">@csrf
    <div class="flex-1 min-w-[260px]"><x-field label="Interest of savers is a cost" name="way" hint="Counted daily, the profit of a month does not wait for the posting"><x-form.select id="way" name="way"><option value="paid" @selected(! $isCounted)>When it is given to them</option><option value="earned" @selected($isCounted)>Day by day, as they earn it</option></x-form.select></x-field></div>
    <button type="submit" class="kade-btn kade-btn-outline">Save</button>
</form></section>

<x-section icon="ph-upload-simple" title="Post Interest" subtitle="Interest is worked out on the balance of every day since the last posting">
    <form method="POST" action="{{ route('savings.post_interest.post') }}" class="flex flex-wrap items-end gap-4">
        @csrf
        <div class="flex-1 min-w-[220px]">
            <x-field label="Product" name="product_id">
                <x-form.select name="product_id">
                    <option value="">-- All Active Products --</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" {{ (isset($selectedProduct) && (string) $selectedProduct === (string) $product->id) ? 'selected' : '' }}>
                            {{ $product->name }} ({{ (float) $product->interest_rate }}%)
                        </option>
                    @endforeach
                </x-form.select>
            </x-field>
        </div>
        <div class="w-56">
            <x-field label="As of Date" name="as_of_date">
                <x-form.input type="date" name="as_of_date" max="{{ today()->subDay()->toDateString() }}" value="{{ $asOfDate ?? today()->subDay()->toDateString() }}" />
            </x-field>
        </div>
        <div class="w-56">
            <x-field label="First day (first posting only)" name="first_day">
                <x-form.input type="date" name="first_day" max="{{ today()->subDay()->toDateString() }}" />
            </x-field>
        </div>
        <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Post interest for selected product(s)? This will create journal entries.">
            <i class="ph ph-calculator"></i>
            Post Interest
        </button>
    </form>
</x-section>

@if(!empty($results))
<x-data-card title="Interest Posting Results" :count="collect($results)->count()">
    <x-slot:actions>
        <span class="text-xs text-gray-400">TZS {{ number_format(collect($results)->sum('interest')) }} total</span>
    </x-slot:actions>

    <table class="kade-table">
        <thead>
            <tr>
                <th>Product</th>
                <th class="text-right">Accounts Posted</th>
                <th class="text-right">Total Interest</th>
                <th>Message</th>
            </tr>
        </thead>
        <tbody>
            @foreach($results as $r)
            <tr>
                <td class="font-semibold" style="color:#4E5186;">{{ $r['product'] }}</td>
                <td class="text-right tabular-nums">{{ number_format($r['accounts']) }}</td>
                <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($r['interest']) }}</td>
                <td>
                    {{ $r['message'] }}
                    @if(!empty($r['errors']))
                        <div class="mt-1">
                            @foreach($r['errors'] as $err)
                                <p class="text-xs text-red-600"><i class="ph ph-warning-circle mr-1"></i>{{ $err }}</p>
                            @endforeach
                        </div>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</x-data-card>
@endif
@endsection