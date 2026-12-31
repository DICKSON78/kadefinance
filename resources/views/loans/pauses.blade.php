@extends('layouts.app')

@section('title', 'Payment pauses - FedhaDesk')

@section('content')
<x-page-head title="Payment pauses" subtitle="A time with nothing to pay, for everyone hit by the same thing" />

<x-stat-cards :cards="$cards" />

<section class="card mb-4">
    <div class="card-header"><h2 class="font-semibold">Pause many loans</h2></div>
    <form data-manual method="GET" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 p-5 items-end">
        <input type="hidden" name="look" value="1">
        @foreach(['product_id' => ['Product', 'All products', $products], 'branch_id' => ['Branch', 'All branches', $branches], 'region_id' => ['Region of the borrower', 'All regions', $regions]] as $name => [$label, $all, $options])
            <x-field :label="$label" :name="$name"><x-form.select :id="$name" :name="$name"><option value="">{{ $all }}</option>@foreach($options as $id => $option)<option value="{{ $id }}" @selected(($filter[$name] ?? null) == $id)>{{ $option }}</option>@endforeach</x-form.select></x-field>
        @endforeach
        <button type="submit" class="kade-btn {{ $count ? 'kade-btn-outline' : 'kade-btn-primary' }} justify-self-start">Find the loans</button>
    </form>
    @if($count !== null)
        <div class="border-t border-[#EDF0F9] p-5">
            @if($count === 0)
                <x-empty icon="ph-magnifying-glass" title="No running loan matches" subtitle="Choose another product, branch or region." />
            @else
                <form method="POST" action="{{ route('loans.pauses.store') }}" class="space-y-4 max-w-2xl" data-confirm="Pause the payments of {{ number_format($count) }} {{ Str::plural('loan', $count) }}?">
                    @csrf
                    @foreach(array_filter($filter) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <p class="font-semibold">{{ number_format($count) }} running {{ Str::plural('loan', $count) }}</p>
                    @include('loans._pause_fields')
                    <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-pause-circle"></i> Pause {{ $count === 1 ? 'it' : 'them' }}</button>
                </form>
            @endif
        </div>
    @endif
</section>

<section class="card">
    <div class="card-header"><h2 class="font-semibold">Pauses given</h2></div>
    <x-list-tools :rows="$pauses" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Loan</th><th>Borrower</th><th>From</th><th>Until</th><th class="text-right">Interest added</th><th>Reason</th><th></th></tr></thead>
        <tbody>
            @forelse($pauses as $pause)
                <tr>
                    <td>@if($pause->loan)<a href="{{ route('loans.show', $pause->loan) }}#payments" class="font-medium text-[#4E5186] hover:underline">{{ $pause->loan->loan_no }}</a>@endif</td><td><x-person :of="$pause->loan?->client" /></td>
                    <td>{{ $pause->starts_on->format('d M Y') }}</td><td>{{ $pause->endsOn()->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($pause->interest_added) }}</td><td class="!whitespace-normal min-w-52">{{ $pause->reason }}</td>
                    <td class="text-right">@if($pause->cancelled_at)<span class="badge badge-gray">Taken back</span>@elseif(in_array($pause->loan?->status, ['Disbursed', 'Active']))<form method="POST" action="{{ route('loans.pauses.cancel', $pause) }}" class="inline" data-confirm="Take this pause back? The old dates apply again and payments made since are counted again.">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Take back</button></form>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty icon="ph-pause-circle" title="No pauses yet" subtitle="Pause one loan from its own page, or many from here." /></td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($pauses->hasPages())<div class="px-5 py-4">{{ $pauses->links() }}</div>@endif
</section>
@endsection
