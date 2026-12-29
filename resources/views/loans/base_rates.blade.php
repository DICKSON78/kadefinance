@extends('layouts.app')
@section('title', 'Base rates - FedhaDesk')
@section('content')
<x-page-head title="Base rates" subtitle="Loans that follow a rate change with it by themselves"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRate')"><i class="ph ph-plus"></i> Add base rate</button></x-slot:actions></x-page-head>
<div class="grid lg:grid-cols-2 gap-4 items-start">
    @forelse($rates as $rate)
        @php $now = $rate->values->first(fn ($value) => $value->starts_on->lte(today())); @endphp
        <section class="card">
            <div class="card-header"><div><h2 class="font-semibold">{{ $rate->name }}</h2><p class="text-xs text-gray-600">{{ number_format($loans[$rate->id] ?? 0) }} running loans follow it</p></div><strong class="text-lg tabular-nums">{{ $now ? (float) $now->rate.'%' : 'Not yet' }}</strong></div>
            <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>From</th><th class="text-right">A year</th><th></th></tr></thead><tbody>
                @foreach($rate->values as $value)<tr><td>{{ $value->starts_on->format('d M Y') }}@if($value->is($now))<span class="badge badge-green ml-2">Now</span>@elseif($value->starts_on->isFuture())<span class="badge badge-amber ml-2">Coming</span>@endif</td><td class="text-right tabular-nums">{{ (float) $value->rate }}%</td>
                    <td class="text-right">@if($value->starts_on->isFuture())<form method="POST" action="{{ route('loans.base_rates.forget', [$rate, $value]) }}" data-confirm="Take this change away?">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Take away</button></form>@endif</td></tr>@endforeach
            </tbody></table></div>
            <form method="POST" action="{{ route('loans.base_rates.change', $rate) }}" class="p-5 grid sm:grid-cols-[1fr_1fr_auto] gap-3 items-end border-t border-[#EDF0F9]">@csrf
                <x-field label="New rate from" name="starts_on" required><x-form.input type="date" id="starts_{{ $rate->id }}" name="starts_on" min="{{ today()->addDay()->toDateString() }}" required /></x-field>
                <x-field label="% a year" name="rate" required><x-form.input type="number" id="rate_{{ $rate->id }}" name="rate" min="0" max="100" step="any" required /></x-field>
                <button type="submit" class="kade-btn kade-btn-primary">Set</button>
            </form>
        </section>
    @empty
        <section class="card lg:col-span-2"><x-empty icon="ph-chart-line-up" title="No base rates" subtitle="Add one, then choose it on a loan product." /></section>
    @endforelse
</div>
@if($errors->change->any())<div class="notice notice-danger mt-4">{{ $errors->change->first() }}</div>@endif
<x-modal id="newRate" icon="ph-chart-line-up" title="Add base rate"><form method="POST" action="{{ route('loans.base_rates.store') }}" class="space-y-4">@csrf
    <x-field label="Name" name="name" required :error="$errors->first('name')"><x-form.input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Bank of Tanzania policy rate" required /></x-field>
    <x-field label="Rate now (% a year)" name="rate" required :error="$errors->first('rate')"><x-form.input type="number" id="rate" name="rate" min="0" max="100" step="any" value="{{ old('rate') }}" required /></x-field>
    @include('insurer._buttons', ['modal' => 'newRate', 'label' => 'Save'])</form></x-modal>
@if($errors->hasAny(['name', 'rate']))<script>document.addEventListener('DOMContentLoaded', () => openModal('newRate'))</script>@endif
@endsection
