@extends('layouts.app')
@section('title', 'Repeating entries - FedhaDesk')
@section('content')
@php use App\Models\RecurringEntry; use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Repeating entries" subtitle="Bills and journals that come back by themselves"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRepeat')"><i class="ph ph-plus"></i> Bill that repeats</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-repeat', 'Repeating', number_format($active), $stopped ? $stopped.' stopped' : 'None stopped'],
    ['ph-calendar-dots', 'Each month', Money::short($monthly), 'On average'],
    ['ph-calendar-check', 'Next', $next?->nextOn()?->format('d M Y') ?? 'Nothing', $next->name ?? 'Nothing repeats yet'],
    ['ph-warning', 'Could not be written', number_format($problems), $problems ? 'See why below' : 'All is well'],
]" />
<x-data-card :rows="$entries" title="All of them" :count="$entries->total()"><table class="kade-table"><thead><tr><th>What</th><th>Comes back</th><th>Next</th><th class="text-right">Amount (TZS)</th><th class="text-right">Written</th><th></th></tr></thead><tbody>
    @forelse($entries as $entry)<tr class="{{ $entry->is_active ? '' : 'opacity-60' }}"><td><span class="font-medium">{{ $entry->name }}</span><span class="block text-xs text-gray-600">{{ $entry->kind === RecurringEntry::BILL ? 'Bill of '.$entry->data['supplier'] : 'Journal, saved as a draft' }}{{ $entry->branch ? ', '.$entry->branch->name : '' }}</span>@if($entry->problem)<span class="block text-xs text-red-700">{{ $entry->problem }}</span>@endif</td><td>{{ RecurringEntry::EVERY[$entry->every_months] }}</td><td class="whitespace-nowrap">{{ $entry->is_active ? ($entry->nextOn()?->format('d M Y') ?? 'Finished') : 'Stopped' }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($entry->amount()) }}</td><td class="text-right tabular-nums">{{ $entry->times_done }}</td>
        <td class="text-right"><form method="POST" action="{{ route('accounting.repeating.toggle', $entry) }}">@csrf<button class="kade-btn kade-btn-outline kade-btn-xs">{{ $entry->is_active ? 'Stop' : 'Start again' }}</button></form></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-repeat" title="Nothing repeats yet" subtitle="Add a bill such as rent here, or open a journal and choose Repeat." /></td></tr>@endforelse</tbody></table></x-data-card>
@if($entries->hasPages())<div class="mt-4">{{ $entries->links() }}</div>@endif
<x-modal id="newRepeat" size="lg" icon="ph-repeat" title="Bill that repeats" subtitle="It is recorded on its day and waits to be paid"><x-cost-form :action="route('accounting.repeating.store')" :rules="$rules" :vendors="$vendors" modal="newRepeat" label="Save" :spread="false">
    <x-field label="What for" name="name" required><x-form.input id="name" name="name" maxlength="120" value="{{ old('name') }}" placeholder="Office rent" required /></x-field>
    <x-field label="Supplier" name="supplier" required><x-form.input id="supplier" name="supplier" list="newRepeatKnown" maxlength="255" x-model="who" @change="meet()" required /></x-field>
    <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="0.01" x-model="amount" required /></x-field>
    <x-field label="Account" name="coa_id" required><x-form.select id="coa_id" name="coa_id" required><option value="">Choose an account</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('coa_id') == $account->id)>{{ $account->name }}</option>@endforeach</x-form.select></x-field>
    @include('accounting._repeat_times')
    <x-field label="Days to pay it" name="due_days"><x-form.input type="number" id="due_days" name="due_days" min="0" max="365" value="{{ old('due_days', 7) }}" /></x-field>
    @if($branches->isNotEmpty())<x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">Head office</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>@endif
</x-cost-form></x-modal>
@if($errors->any() && old('supplier'))@push('scripts')<script>openModal('newRepeat')</script>@endpush @endif
@endsection
