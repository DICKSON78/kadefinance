@extends('layouts.app')

@section('title', $claim->claim_no.' - FedhaDesk')

@section('content')
@php
    use App\Services\Insurance\Claims;
    use App\Support\Money;
    $policy = $claim->policy;
    $next = $claim->nextStep();
    $dated = $next && in_array($next['key'], Claims::DATED_STEPS, true);
    $stepText = ['acknowledged_on' => 'Claim acknowledged', 'documents_on' => 'All documents received', 'assessor_on' => 'Appoint assessor', 'report_on' => 'Record assessor report', 'voucher_on' => 'Voucher sent', 'signed_on' => 'Voucher signed'];
    $mayBeFast = $fastLimit > 0 && $claim->isOpen() && $next && $next['key'] === 'assessor_on' && (float) $claim->estimate <= $fastLimit;
    $suggested = max(0, (float) $claim->assessed_amount - (float) $claim->excess);
    $reinsured = $claim->cessions->sum('incurred');
@endphp
<x-page-head :title="$claim->claim_no" :subtitle="e($claim->cause).', '.e($policy->customer->name)" :backUrl="route('ins.claims.index')">
    <x-slot:actions>
        @if($claim->approved_amount !== null)<a href="{{ route('ins.claims.voucher', $claim) }}" data-look="page" data-look-url="{{ route('ins.claims.voucher', $claim) }}" data-look-name="Discharge voucher {{ $claim->claim_no }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Discharge voucher</a>@endif
        @if($claim->isOpen())
            @can('ins.claims')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('reserve')">Change reserve</button>@endcan
        @else
            @can('ins.claims_approve')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('reopen')">Open again</button>@endcan
        @endif
        @can('ins.cash')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('record')">Fee or recovery</button>@endcan
        @if($claim->isOpen())
            @can('ins.claims_approve')
                @if($claim->total('Payment') == 0)<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('reject')">Reject</button>@endif
                @if($next && $next['key'] === 'decided_on')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('approve')"><i class="ph ph-check"></i> Approve</button>@endif
            @endcan
            @if($mayBeFast)@can('ins.claims')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('fast')"><i class="ph ph-lightning"></i> Without an assessor</button>@endcan @endif
            @if($dated)@can('ins.claims')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('step')">{{ $stepText[$next['key']] }}</button>@endcan @endif
            @if($next && $next['key'] === 'paid')@can('ins.cash')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('pay')"><i class="ph ph-hand-deposit"></i> Pay claim</button>@endcan @endif
        @endif
    </x-slot:actions>
</x-page-head>
<x-hero :of="$policy->customer" :title="$policy->customer->name" over="Claim" :status="$claim->status" :tone="$claim->tone()" :facts="[['ph-hash', $claim->claim_no], ['ph-shield-check', $policy->policy_no], ['ph-phone', $policy->customer->phone]]" />

@if($claim->isLate())<div class="notice notice-danger mb-4"><span><strong>{{ $next['label'] }} was due on {{ $next['due']->format('d M Y') }}.</strong></span></div>@endif
@if($claim->status === 'Rejected')
    <div class="notice notice-{{ $claim->isUntold() ? 'warning' : 'info' }} mb-4 flex-wrap justify-between"><span><strong>{{ $claim::REFUSALS[$claim->refusal_reason][0] ?? 'The claim was refused' }}.</strong> {{ $claim->decision_note }}
        @if($claim->refusal_told_on)<span class="block">The claimant was told on {{ $claim->refusal_told_on->format('d M Y') }}: {{ mb_strtolower($claim->refusal_told_how) }}.</span>@elseif($claim->refused_on)<span class="block">Give the claimant the letter by {{ $claim->refused_on->copy()->addDays($claim::TELL_DAYS)->format('d M Y') }}.</span>@endif</span>
        <span class="flex flex-wrap gap-2">@foreach(['sw' => 'Barua', 'en' => 'Letter'] as $lang => $label)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" data-look="page" data-look-url="{{ route('ins.claims.refusal', [$claim, 'lang' => $lang]) }}" data-look-name="{{ $label }} {{ $claim->claim_no }}"><i class="ph ph-file-pdf"></i> {{ $label }}</button>@endforeach
            @if($claim->isUntold()) @can('ins.claims')<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('told')">They were told</button>@endcan @endif</span></div>
@endif
@if($overdueAtLoss > 0)<div class="notice notice-warning mb-4"><span><strong>TZS {{ number_format($overdueAtLoss) }} of premium was late on the day of the loss.</strong> Check the policy terms before deciding.</span></div>@endif
@if($claim->reportedLate())<div class="notice notice-warning mb-4"><span>The loss was reported {{ (int) $claim->loss_on->diffInDays($claim->notified_on) }} days after it happened. The time allowed is {{ $claim::REPORT_DAYS }} days.</span></div>@endif

@if($claim->screening !== null || ($hasChecks && $claim->isOpen()))
    <section class="card mb-4 p-5 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0"><h2 class="font-semibold">Claim checks <span class="badge badge-{{ $claim->screening === null ? 'gray' : ($claim->screening === [] ? 'green' : 'amber') }} ml-1">{{ $claim->screening === null ? 'Not checked yet' : ($claim->screening === [] ? 'Nothing found' : count($claim->screening).' to look at') }}</span></h2>
            <ul class="mt-2 space-y-1.5 text-sm">@foreach($claim->screening ?? [] as $found)<li class="flex items-start gap-2"><i class="ph-fill {{ $found['action'] === 'stop' ? 'ph-prohibit text-red-700' : 'ph-flag text-amber-700' }} text-lg shrink-0"></i><span>{{ $found['text'] }}@if($found['action'] === 'stop') <strong>Approval is stopped.</strong>@endif</span></li>@endforeach</ul>
            @if($claim->screened_at)<p class="text-xs text-gray-600 mt-2">Checked {{ $claim->screened_at->format('d M Y H:i') }}</p>@endif</div>
        @if($claim->isOpen())@can('ins.claims')<form method="POST" action="{{ route('ins.claims.screen', $claim) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-arrows-clockwise"></i> {{ $claim->screening === null ? 'Check now' : 'Check again' }}</button></form>@endcan @endif
    </section>
@endif
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-vault" label="Set aside" :value="Money::short($claim->reserve())" :hint2="'First estimate '.Money::short($claim->estimate)" />
    <x-stat-card icon="ph-hand-deposit" label="Paid" :value="Money::short($claim->total('Payment'))" :hint2="$claim->approved_amount !== null ? Money::short($claim->approved_amount).' approved' : 'No amount approved yet'" />
    <x-stat-card icon="ph-scales" label="Total cost" :value="Money::short($claim->incurred())" hint2="With fees, less recoveries" />
    <x-stat-card icon="ph-share-network" label="Reinsurers pay" :value="Money::short($reinsured)" :hint2="Money::short($claim->incurred() - $reinsured).' stays with the company'" />
</div>

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Steps</h2></div>
            <ol class="divide-y divide-gray-100">
                @foreach($claim->steps() as $step)
                    @php $late = $step['done'] ? ($step['due'] && $step['done']->gt($step['due'])) : ($claim->isOpen() && $step['due']?->lt(today())); @endphp
                    <li class="flex items-center gap-3 px-5 py-3">
                        <i class="ph-fill {{ $step['done'] ? 'ph-check-circle' : 'ph-circle' }} text-xl" style="color:{{ $step['done'] ? '#4E5186' : '#C9CDE0' }}"></i>
                        <span class="min-w-0 flex-1"><span class="text-sm {{ $next && $next['key'] === $step['key'] ? 'font-semibold' : 'font-medium' }}">{{ $step['label'] }}</span><span class="block text-xs text-gray-600">{{ $step['by'] }}{{ $step['due'] ? ', by '.$step['due']->format('d M Y') : '' }}</span></span>
                        @if($step['done'])<span class="badge {{ $late ? 'badge-amber' : 'badge-green' }}">{{ $step['done']->format('d M Y') }}{{ $late ? ', late' : '' }}</span>@elseif($late)<span class="badge badge-red">Late</span>@endif
                    </li>
                @endforeach
            </ol>
        </section>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Money</h2></div>
            <div class="overflow-x-auto"><table class="kade-table">
                <thead><tr><th>Date</th><th>What</th><th>To or from</th><th class="text-right">Amount</th></tr></thead>
                <tbody>@foreach($claim->movements->sortByDesc('id') as $row)
                    <tr><td class="whitespace-nowrap">{{ $row->moved_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $row->author?->name }}</span></td><td>{{ ['Reserve' => 'Set aside', 'Payment' => 'Claim paid', 'Fee' => 'Fee', 'Recovery' => 'Recovered'][$row->type] }}<span class="block text-xs text-gray-600">{{ $row->note }}</span></td><td>{{ $row->payee ?? '—' }}<span class="block text-xs text-gray-600">{{ $row->reference }}</span></td><td class="text-right tabular-nums font-semibold">{{ $row->type === 'Reserve' && $row->amount > 0 ? '+' : '' }}{{ number_format($row->amount) }}</td></tr>
                @endforeach</tbody>
            </table></div>
        </section>
        @include('partials.documents', ['kind' => 'claim', 'owner' => $claim, 'types' => \App\Models\Insurance\Claim::DOCUMENTS, 'canAdd' => Gate::allows('ins.claims'), 'canDelete' => Gate::allows('ins.claims') && $claim->isOpen()])
    </div>
    <div class="space-y-4">
        <x-terms title="Loss" :items="array_filter([
            'Policy' => $policy->policy_no, 'Product' => $policy->product->name, 'Item' => $claim->item ? trim($claim->item->description.' '.$claim->item->identifier) : 'Whole policy', 'Sum insured' => 'TZS '.number_format($claim->item?->sum_insured ?? $policy->sum_insured),
            'Date of loss' => $claim->loss_on->format('d M Y'), 'Reported' => $claim->notified_on->format('d M Y'), 'Place' => $claim->place, 'Claimant' => $claim->claimant_name, 'Phone' => $claim->claimant_phone,
        ])" />
        <a href="{{ route('ins.policies.show', $policy) }}" class="kade-btn kade-btn-outline w-full"><i class="ph ph-shield-check"></i> Open policy</a>
        @if($claim->description)<section class="card p-5"><h2 class="font-semibold mb-2">What happened</h2><p class="text-sm whitespace-pre-line">{{ $claim->description }}</p></section>@endif
        @if($claim->assessor_name || $claim->without_assessor)
            <x-terms title="Assessment" :items="array_filter(['Assessor' => $claim->assessor_name ?? ($claim->without_assessor ? 'None sent' : null), 'How' => $claim->without_assessor ? $claim->report_note : null, 'Phone' => $claim->assessor_phone, 'Assessed loss' => $claim->assessed_amount === null ? null : 'TZS '.number_format($claim->assessed_amount), 'Excess' => $claim->assessed_amount === null ? null : 'TZS '.number_format($claim->excess), 'Approved' => $claim->approved_amount === null ? null : 'TZS '.number_format($claim->approved_amount), 'Decided by' => $claim->decider?->name, 'Report' => $claim->report_note])" />
        @endif
        @if($claim->shares->isNotEmpty())
            <section class="card p-5"><h2 class="font-semibold mb-3">Reinsurers</h2><ul class="space-y-2 text-sm">@foreach($claim->shares as $share)<li class="flex justify-between gap-3"><span>{{ $share->reinsurer->name }}<span class="block text-xs text-gray-600">{{ $share->treaty?->name ?? 'Facultative' }}{{ $share->kind === 'Excess of loss' ? ', above '.Money::short($share->retention) : ', '.round($share->share * 100, 2).'%' }}</span></span><span class="tabular-nums">{{ number_format($claim->cessions->where('claim_share_id', $share->id)->sum('incurred')) }}</span></li>@endforeach</ul></section>
        @endif
    </div>
</div>

@if($dated)@can('ins.claims')
    <x-modal id="step" icon="ph-list-checks" :title="$stepText[$next['key']]"><form method="POST" action="{{ route('ins.claims.step', $claim) }}" class="space-y-4">@csrf<input type="hidden" name="step" value="{{ $next['key'] }}">
        <x-field label="Date" name="s_date" required><x-form.input type="date" id="s_date" name="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
        @if($next['key'] === 'assessor_on')
            <x-field label="Assessor or loss adjuster" name="s_name" required><x-form.input id="s_name" name="assessor_name" required /></x-field><x-field label="Phone" name="s_phone"><x-form.input type="tel" id="s_phone" name="assessor_phone" /></x-field>
        @elseif($next['key'] === 'report_on')
            <x-field label="Assessed loss (TZS)" name="s_amount" required hint="Before the excess"><x-form.input type="number" id="s_amount" name="assessed_amount" min="0" step="0.01" required /></x-field><x-field label="What the report says" name="s_note"><x-form.textarea id="s_note" name="report_note" rows="3" maxlength="1000"></x-form.textarea></x-field>
        @endif
        @include('insurer._buttons', ['modal' => 'step', 'label' => 'Save'])
    </form></x-modal>
@endcan @endif
@if($claim->isOpen())
    @can('ins.claims')<x-modal id="reserve" icon="ph-vault" title="Change reserve" subtitle="Money kept for this claim that is not paid yet"><form method="POST" action="{{ route('ins.claims.reserve', $claim) }}" class="space-y-4">@csrf<x-field label="Set aside (TZS)" name="r_amount" required><x-form.input type="number" id="r_amount" name="amount" min="0" step="0.01" value="{{ $claim->reserve() }}" required /></x-field><x-field label="Why" name="r_note" required><x-form.input id="r_note" name="note" maxlength="500" required /></x-field>@include('insurer._buttons', ['modal' => 'reserve', 'label' => 'Save'])</form></x-modal>@endcan
    @can('ins.claims_approve')
        <x-modal id="approve" icon="ph-check-circle" title="Approve claim"><form method="POST" action="{{ route('ins.claims.decide', $claim) }}" class="space-y-4">@csrf<input type="hidden" name="decision" value="approve"><p class="text-sm">Assessed loss TZS {{ number_format((float) $claim->assessed_amount) }}, less an excess of TZS {{ number_format((float) $claim->excess) }}.</p><x-field label="To pay (TZS)" name="a_amount" required><x-form.input type="number" id="a_amount" name="amount" min="1" step="0.01" value="{{ $suggested }}" required /></x-field><x-field :label="$claim->screening ? 'Why pay in spite of the checks' : 'Note'" name="a_note" :required="(bool) $claim->screening"><x-form.input id="a_note" name="note" maxlength="1000" :required="(bool) $claim->screening" /></x-field>@include('insurer._buttons', ['modal' => 'approve', 'label' => 'Approve'])</form></x-modal>
        <x-modal id="reject" icon="ph-x-circle" title="Reject claim"><form method="POST" action="{{ route('ins.claims.decide', $claim) }}" class="space-y-4">@csrf<input type="hidden" name="decision" value="reject"><x-field label="Reason" name="j_reason" required><x-form.select id="j_reason" name="reason" required><option value="">Choose</option>@foreach($claim::REFUSALS as $value => $words)<option value="{{ $value }}">{{ $words[0] }}</option>@endforeach</x-form.select></x-field><x-field label="Explain it" name="j_note" required hint="This stands in the letter to the claimant"><x-form.textarea id="j_note" name="note" rows="3" maxlength="1000" required></x-form.textarea></x-field>@include('insurer._buttons', ['modal' => 'reject', 'label' => 'Reject claim'])</form></x-modal>
    @endcan
    @if($next && $next['key'] === 'paid')@can('ins.cash')
        <x-modal id="pay" icon="ph-hand-deposit" title="Pay claim"><form method="POST" action="{{ route('ins.claims.pay', $claim) }}" class="space-y-4">@csrf<x-field label="Paid to" name="p_payee" required><x-form.input id="p_payee" name="payee" value="{{ $claim->claimant_name }}" required /></x-field>@include('insurer._money_fields', ['id' => 'pay', 'date' => 'moved_on', 'amount' => $payable])@include('insurer._buttons', ['modal' => 'pay', 'label' => 'Save payment'])</form></x-modal>
    @endcan @endif
@else
    @can('ins.claims_approve')<x-modal id="reopen" icon="ph-arrow-counter-clockwise" title="Open claim again"><form method="POST" action="{{ route('ins.claims.reopen', $claim) }}" class="space-y-4">@csrf<x-field label="Set aside now (TZS)" name="o_amount" required><x-form.input type="number" id="o_amount" name="amount" min="0" step="0.01" required /></x-field><x-field label="Why" name="o_reason" required><x-form.input id="o_reason" name="reason" maxlength="500" required /></x-field>@include('insurer._buttons', ['modal' => 'reopen', 'label' => 'Open again'])</form></x-modal>@endcan
@endif
@can('ins.cash')<x-modal id="record" icon="ph-coins" title="Fee or recovery"><form method="POST" action="{{ route('ins.claims.record', $claim) }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4"><x-field label="What" name="f_type" required><x-form.select id="f_type" name="type" required><option value="Fee">Fee paid to an assessor or lawyer</option><option value="Recovery">Money recovered from salvage or a third party</option></x-form.select></x-field><x-field label="Paid to, or received from" name="f_payee" required><x-form.input id="f_payee" name="payee" required /></x-field></div>@include('insurer._money_fields', ['id' => 'fee', 'date' => 'moved_on'])@include('insurer._buttons', ['modal' => 'record', 'label' => 'Save'])</form></x-modal>@endcan
@if($mayBeFast)@can('ins.claims')
    <x-modal id="fast" icon="ph-lightning" title="Settle without an assessor" subtitle="For losses up to TZS {{ number_format($fastLimit) }}"><form method="POST" action="{{ route('ins.claims.fast', $claim) }}" class="space-y-4">@csrf
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Loss (TZS)" name="q_amount" required hint="Before the excess"><x-form.input type="number" id="q_amount" name="assessed_amount" min="1" max="{{ $fastLimit }}" step="0.01" value="{{ (float) $claim->estimate }}" required /></x-field>
        <x-field label="Date" name="q_date" required><x-form.input type="date" id="q_date" name="date" min="{{ $claim->documents_on?->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field></div>
        <x-field label="How the loss was worked out" name="q_note" required><x-form.textarea id="q_note" name="report_note" rows="3" maxlength="1000" placeholder="Repair invoice, photos" required></x-form.textarea></x-field>
        <p class="text-sm text-gray-600">Somebody who approves claims decides next. The voucher is due by {{ $claim->documents_on?->copy()->addDays($claim::FAST_DAYS)->format('d M Y') }}.</p>
        @include('insurer._buttons', ['modal' => 'fast', 'label' => 'Save'])</form></x-modal>
@endcan @endif
@if($claim->isUntold()) @can('ins.claims')
    <x-modal id="told" icon="ph-envelope-simple" title="The claimant was told why" subtitle="{{ $claim->claimant_name }}"><form method="POST" action="{{ route('ins.claims.told', $claim) }}" class="space-y-4">@csrf
        <x-field label="How" name="told_how" required><x-form.select id="told_how" name="told_how" required>@foreach($claim::TOLD_HOW as $how)<option>{{ $how }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Day" name="told_on" required><x-form.input type="date" id="told_on" name="told_on" min="{{ $claim->refused_on->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
        @include('insurer._buttons', ['modal' => 'told', 'label' => 'Save'])</form></x-modal>
@endcan @endif
@endsection
