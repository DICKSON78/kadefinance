@extends('layouts.app')

@section('title', 'Member loans - FedhaDesk')

@section('content')
@php use App\Support\Money; $waiting = $requests->where('status', 'Waiting'); $link = fn ($show) => route('vicoba.loans', array_filter(['show' => $show, 'group' => request('group')])); $rows = $tab === 'late' ? $late : ($tab === 'closed' ? $closed : $open); @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Member loans" subtitle="A loan is asked for here, and given at a meeting"><x-slot:actions>@include('vicoba._picker')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('ask')"><i class="ph ph-plus"></i> Loan request</button></x-slot:actions></x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Waiting for an answer" :value="number_format($waiting->count())" :hint2="Money::short($waiting->sum('amount'))" :href="$link('requests')" />
    <x-stat-card icon="ph-hand-coins" label="Open loans" :value="number_format($open->count())" :href="$link('open')" hint2="Given and not finished" />
    <x-stat-card icon="ph-scales" label="Members owe" :value="Money::short($open->sum('balance'))" hint2="With interest" />
    <x-stat-card icon="ph-warning" label="Late" :value="Money::short($late->sum(fn ($loan) => $loan->arrears))" :hint2="$late->count().' loans'" :href="$link('late')" />
</div>
<section class="card">
    <div class="card-header"><div class="kade-tabs">@foreach(['requests' => 'Requests', 'open' => 'Open', 'late' => 'Late', 'closed' => 'Closed'] as $key => $label)<a href="{{ $link($key) }}" class="kade-tab {{ $tab === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div></div>
    <x-list-tools :rows="$closed" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
    @if($tab === 'requests')
        <table class="kade-table"><thead><tr><th>Member</th><th class="text-right">Amount</th><th>Weeks</th><th>For</th><th>Asked on</th><th>Answer</th><th></th></tr></thead><tbody>
            @forelse($requests as $one)
                <tr><td><x-person :of="$one->member" :sub="$chosen ? null : $one->group->name" /></td><td class="text-right tabular-nums">{{ number_format($one->amount) }}</td><td>{{ $one->weeks }}</td>
                    <td>{{ $one->purpose }}@if($one->guarantors)<span class="block text-xs text-gray-500">Guarantors: {{ $people->whereIn('id', $one->guarantors)->map->name->implode(', ') }}</span>@endif</td><td>{{ $one->requested_on->format('d M Y') }}</td>
                    <td><span class="badge badge-{{ ['Waiting' => 'amber', 'Approved' => 'green', 'Given' => 'green', 'Refused' => 'red', 'Cancelled' => 'gray'][$one->status] }}">{{ $one->status === 'Approved' ? 'Agreed, not given yet' : $one->status }}</span>@if($one->decision_note)<span class="block text-xs text-gray-500">{{ $one->decision_note }}</span>@endif</td>
                    <td class="text-right">
                        @cannot('vicoba.decide')@if($one->status === 'Waiting')<span class="text-xs text-gray-500">A director decides</span>@endif @else
                        @if($one->status === 'Waiting')
                            <div class="flex justify-end gap-2"><form method="POST" action="{{ route('vicoba.loans.decide', $one) }}">@csrf<input type="hidden" name="decision" value="Approved"><input type="hidden" name="group" value="{{ request('group') }}"><button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Agree</button></form><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="openModal('refuse{{ $one->id }}')">Refuse</button></div>
                        @elseif($one->status === 'Approved')
                            <form method="POST" action="{{ route('vicoba.loans.decide', $one) }}" data-confirm="Cancel this request?">@csrf<input type="hidden" name="decision" value="Cancelled"><input type="hidden" name="group" value="{{ request('group') }}"><button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Cancel</button></form>
                        @elseif($one->loan_id)<a href="{{ route('vicoba.loans.show', $one->loan_id) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open loan</a>@endif
                        @endcannot
                    </td></tr>
            @empty<tr><td colspan="7"><x-empty icon="ph-hand-coins" title="No requests yet" /></td></tr>@endforelse</tbody></table>
    @else
        <table class="kade-table"><thead><tr><th>Loan</th><th>Member</th><th class="text-right">Given</th><th class="text-right">Owes</th><th class="text-right">Late</th><th>{{ $tab === 'closed' ? 'Closed on' : 'Must end by' }}</th><th></th></tr></thead><tbody>
            @forelse($rows as $loan)
                <tr><td><a href="{{ route('vicoba.loans.show', $loan) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $loan->loan_no }}</a>@if($loan->isEmergency())<span class="block text-xs text-gray-500">Emergency</span>@endif</td><td><x-person :of="$loan->member" :sub="$chosen ? null : $loan->group->name" /></td>
                    <td class="text-right tabular-nums">{{ number_format($loan->principal) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($loan->balance) }}</td>
                    <td class="text-right tabular-nums {{ $tab !== 'closed' && $loan->arrears > 0 ? 'text-red-700 font-semibold' : 'text-gray-500' }}">{{ $tab === 'closed' ? '' : number_format($loan->arrears) }}</td>
                    <td>{{ $tab === 'closed' ? ($loan->closed_at?->format('d M Y').($loan->status === 'Written_Off' ? ', written off' : '')) : $loan->due_at?->format('d M Y') }}</td>
                    <td class="text-right"><a href="{{ route('vicoba.loans.show', $loan) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
            @empty<tr><td colspan="7"><x-empty icon="ph-hand-coins" :title="$tab === 'late' ? 'No loan is late' : 'No loans here'" /></td></tr>@endforelse</tbody></table>
        @if($tab === 'closed' && $closed->hasPages())<div class="px-5 py-4">{{ $closed->links() }}</div>@endif
    @endif
    </div>
</section>
@foreach($waiting as $one)
<x-modal :id="'refuse'.$one->id" icon="ph-x-circle" title="Refuse the request" :subtitle="$one->member->name.', TZS '.number_format($one->amount)"><form method="POST" action="{{ route('vicoba.loans.decide', $one) }}" class="space-y-4">@csrf<input type="hidden" name="decision" value="Refused"><input type="hidden" name="group" value="{{ request('group') }}">
    <x-field label="Reason, for the member" name="decision_note" required><x-form.input name="decision_note" required maxlength="160" /></x-field>@include('vicoba._foot', ['id' => 'refuse'.$one->id, 'label' => 'Refuse'])</form></x-modal>
@endforeach
<x-modal id="ask" icon="ph-hand-coins" title="Loan request" size="lg"><form method="POST" action="{{ route('vicoba.loans.ask') }}" class="space-y-4">@csrf<input type="hidden" name="group" value="{{ request('group') }}">
    <x-field label="Member" name="member_id" required :error="$errors->first('member_id')"><x-form.select name="member_id" required>@include('vicoba._people')</x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="amount" required :error="$errors->first('amount')"><x-form.input type="number" min="1" name="amount" :value="old('amount')" required /></x-field><x-field label="Weeks to repay" name="weeks" required :error="$errors->first('weeks')"><x-form.input type="number" min="1" name="weeks" :value="old('weeks', ($chosen ?? $groups->first())->config['cycle_weeks'])" required /></x-field></div>
    @if($ends)<p class="text-sm text-gray-600">The cycle ends on {{ $ends->format('d M Y') }}; the loan must be paid by then.</p>@endif
    <x-field label="What it is for" name="purpose"><x-form.input name="purpose" :value="old('purpose')" maxlength="160" /></x-field>
    <x-field label="Guarantors" name="guarantors" hint="Other members of the same group. Hold Ctrl to choose more than one."><select name="guarantors[]" multiple size="5" class="kade-input !h-auto">@foreach($people as $person)<option value="{{ $person->id }}" @selected(in_array($person->id, old('guarantors', [])))>{{ $person->name }}{{ $chosen ? '' : ' ('.$person->group->name.')' }}</option>@endforeach</select></x-field>
    @include('vicoba._foot', ['id' => 'ask', 'label' => 'Save request'])</form></x-modal>
@endif
@endsection
