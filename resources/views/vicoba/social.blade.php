@extends('layouts.app')

@section('title', 'Social fund - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Social fund" subtitle="Members help each other in hard times. It is never lent or shared out as profit."><x-slot:actions>@include('vicoba._picker')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('help')"><i class="ph ph-first-aid-kit"></i> Help a member</button></x-slot:actions></x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4"><x-stat-card icon="ph-first-aid-kit" label="In the fund" :value="Money::short($held)" hint2="Ready to help with" /><x-stat-card icon="ph-arrow-down" label="Members brought" :value="Money::short($brought)" hint2="At meetings" /><x-stat-card icon="ph-hand-heart" label="Given as help" :value="Money::short($given)" :hint2="\App\Support\Money::share($given, $brought, 'of what was brought')" /><x-stat-card icon="ph-users-three" label="Members helped" :value="number_format($helped)" hint2="At least once" /></div>
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-4 items-start">
    <section class="card"><div class="card-header"><h2 class="font-semibold">Help given</h2></div><x-list-tools :rows="$payouts" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th><th>Member</th><th>For</th><th>Note</th><th class="text-right">Amount</th></tr></thead><tbody>
        @forelse($payouts as $row)<tr><td>{{ $row->happened_on->format('d M Y') }}</td><td class="font-medium">{{ $row->member?->name }}@unless($chosen)<span class="block text-xs font-normal text-gray-500">{{ $row->group->name }}</span>@endunless</td><td>{{ $row->category ?? 'Other need' }}</td><td class="text-gray-600">{{ $row->note === $row->category ? '' : $row->note }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->amount) }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-first-aid-kit" title="Nobody was helped yet" /></td></tr>@endforelse</tbody></table></div>@if($payouts->hasPages())<div class="px-5 py-4">{{ $payouts->links() }}</div>@endif</section>
    <section class="card p-5"><h2 class="font-semibold mb-3">What the help was for</h2><x-share-bars :rows="$byReason" empty="No help given yet." /></section>
</div>
<x-modal id="help" icon="ph-first-aid-kit" title="Help a member" subtitle="Paid in cash from the money box"><form method="POST" action="{{ route('vicoba.social.help') }}" class="space-y-4">@csrf
    <x-field label="Member" name="member_id" required><x-form.select name="member_id" required>@include('vicoba._people')</x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="For" name="reason" required><x-form.select name="reason" required>@foreach(\App\Services\VicobaMoney::HELP as $reason)<option @selected(old('reason') === $reason)>{{ $reason }}</option>@endforeach</x-form.select></x-field><x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" min="1" name="amount" :value="old('amount')" required /></x-field></div>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field><x-field label="Note" name="note"><x-form.input name="note" :value="old('note')" maxlength="200" /></x-field></div>
    @include('vicoba._foot', ['id' => 'help', 'label' => 'Pay the help'])</form></x-modal>
@endif
@endsection
