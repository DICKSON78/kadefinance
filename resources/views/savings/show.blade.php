@extends('layouts.app')

@section('title', 'Account ' . $account->account_no . ' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $product = $account->product;
    $transactions = $account->transactions;
    $today = $transactions->whereIn('type', ['Withdrawal', 'Transfer_Out'])->where('created_at', '>=', today())->sum('amount');
    $locked = $account->lockedUntil();
    $asleep = $account->status === 'Active' && $account->isWatched();
    $paper = fn (string $route, string $name): string => 'data-look="pdf" data-look-url="'.e(route($route, $account)).'" data-look-name="'.e($name.' '.$account->account_no).'"';
    $limit = fn ($amount) => (float) $amount > 0 ? 'TZS '.number_format($amount) : 'None';
    $canMove = $account->status === 'Active' && auth()->user()->can('savings.transact');
    $minimum = max(500, (float) $product?->min_deposit);
@endphp

<div class="flex flex-wrap items-center justify-between gap-2 mb-4 no-print">
    <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    <div class="flex flex-wrap items-center gap-2">
        @if($asleep && $canMove)<form method="POST" action="{{ route('savings.wake', $account) }}" data-confirm="Did you see the owner and their identity card? A second person has to agree.">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-sun-horizon"></i> Use again</button></form>@endif
        @if($account->status === 'Active' && auth()->user()->can('savings.hold'))<button type="button" onclick="openModal('holdModal')" class="kade-btn kade-btn-outline"><i class="ph ph-lock-simple"></i> Hold</button>@if($account->blocked)<button type="button" onclick="openModal('unblockModal')" class="kade-btn kade-btn-outline"><i class="ph ph-lock-open"></i> Unblock</button>@else<button type="button" onclick="openModal('blockModal')" class="kade-btn kade-btn-outline"><i class="ph ph-prohibit"></i> Block</button>@endif @endif
        @if($account->status === 'Active' && $product?->overdraft_max > 0 && auth()->user()->can('savings.overdraft'))<button type="button" onclick="openModal('overdraftModal')" class="kade-btn kade-btn-outline"><i class="ph ph-trend-down"></i> Overdraft</button>@endif
        @if($account->status === 'Unclaimed' && auth()->user()->can('savings.waive'))<form method="POST" action="{{ route('savings.give_back', $account) }}" data-confirm="Has the owner come? The account opens again with TZS {{ number_format($account->unclaimed_amount) }}.">@csrf<button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-hand-coins"></i> Give back to the owner</button></form>@endif
        @if($canMove)
            @if($loans->isNotEmpty() && $account->balance > 0 && auth()->user()->can('loans.repay'))<button type="button" onclick="openModal('loanModal')" class="kade-btn kade-btn-outline"><i class="ph ph-hand-coins"></i> Pay loan</button>@endif
            @if($charges->isNotEmpty())<button type="button" onclick="openModal('chargeModal')" class="kade-btn kade-btn-outline"><i class="ph ph-receipt"></i> Add charge</button>@endif
            <button type="button" onclick="openModal('closeModalBox')" class="kade-btn kade-btn-outline"><i class="ph ph-x"></i> Close account</button>
            <a href="{{ route('savings.transfer', $account) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-left-right"></i> Transfer</a>
            <button type="button" onclick="openModal('withdrawModal')" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-up"></i> Withdraw</button>
            <button type="button" onclick="openModal('depositModal')" class="kade-btn kade-btn-primary"><i class="ph ph-arrow-down"></i> Deposit</button>
        @endif
    </div>
</div>

<x-hero :of="$account->client" level="1" :title="$account->ownerName() ?: $account->account_no" :over="$product?->name" :status="$account->status" :tone="['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red', 'Unclaimed' => 'amber'][$account->status] ?? 'gray'"
    :facts="[['ph-hash', $account->account_no], ['ph-phone', $account->client?->phone], ['ph-calendar-blank', 'Opened '.$account->opened_at?->format('d M Y')]]">@if($account->is_dormant)<span class="badge badge-amber">Dormant since {{ $account->dormant_date?->format('d M Y') }}</span>@elseif($account->inactive_since)<span class="badge badge-gray">Inactive since {{ $account->inactive_since->format('d M Y') }}</span>@endif @if($account->kind !== 'single')<span class="badge badge-blue">{{ \App\Models\SavingsAccount::KINDS[$account->kind] }}</span>@endif @if($product?->is_compulsory)<span class="badge badge-blue">Compulsory savings</span>@endif</x-hero>

@if($account->client?->died_on)<div class="notice notice-warning mb-4"><i class="ph ph-flower-lotus"></i><span>The owner died on {{ $account->client->died_on->format('d M Y') }}. The money goes to the heirs. <a href="{{ route('savings.estate', $account->client) }}" class="font-semibold underline">Open the estate</a></span></div>@endif
@if($account->blocked)<div class="notice notice-warning mb-4"><i class="ph ph-prohibit"></i><span>{{ \App\Models\SavingsAccount::BLOCKS[$account->blocked] }} since {{ $account->blocked_on?->format('d M Y') }}: {{ $account->block_reason }}</span></div>@endif
@if($asleep)<div class="notice notice-info mb-4"><i class="ph ph-moon"></i><span>Nobody used this account for a long time, so money leaves it only when a second person agrees.</span></div>@endif

@if($account->status === 'Unclaimed')<div class="notice notice-warning mb-4"><i class="ph ph-clock-countdown"></i><span>Nobody used this account for years, so TZS {{ number_format($account->unclaimed_amount) }} moved to unclaimed savings on {{ $account->unclaimed_on?->format('d M Y') }}. It still belongs to the client.</span></div>@endif
@if($due->isNotEmpty())
    <section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Charges due</h2><span class="text-xs text-gray-600">Taken as soon as there is money</span></div><div class="overflow-x-auto"><table class="kade-table"><tbody>
        @foreach($due as $one)<tr><td>{{ $one->charge?->name }}<span class="block text-xs text-gray-600">Since {{ $one->due_on?->format('d M Y') }}</span></td><td class="text-right tabular-nums font-semibold">TZS {{ number_format($one->amount) }}</td><td class="text-right">@can('savings.waive')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.getElementById('waiveForm').action = '{{ route('savings.charges.waive', $one) }}'; openModal('waiveModal')">Waive</button>@endcan</td></tr>@endforeach
    </tbody></table></div></section>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-wallet" label="Balance" value="TZS {{ number_format($account->balance) }}" :hint2="$account->isKeptForGoal() ? 'Locked for '.$account->goal_name : ($locked ? 'Locked in until '.$locked->format('d M Y') : ($account->held_amount > 0 ? 'TZS '.number_format($account->held_amount).' of it is held' : 'All of it is free'))" />
    <x-stat-card icon="ph-arrow-down" label="Paid in" :value="Money::short($transactions->where('type', 'Deposit')->whereNull('reversed_at')->sum('amount'))" hint2="All deposits" />
    <x-stat-card icon="ph-arrow-up" label="Taken out" :value="Money::short($transactions->where('type', 'Withdrawal')->whereNull('reversed_at')->sum('amount'))" hint2="All withdrawals" />
    <x-stat-card icon="ph-percent" label="Interest earned" :value="Money::short($transactions->where('type', 'Interest')->whereNull('reversed_at')->sum('amount'))" hint2="Paid into this account" />
</div>

@if($account->goal_amount > 0)
    @php $share = min(100, max(0, (int) floor($account->balance / $account->goal_amount * 100))); @endphp
    <section class="card p-5 mb-4">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3"><h2 class="font-semibold flex items-center gap-2"><i class="ph ph-target"></i> {{ $account->goal_name }}@if($account->goal_reached_on)<span class="badge badge-green">Reached {{ $account->goal_reached_on->format('d M Y') }}</span>@elseif($account->isKeptForGoal())<span class="badge badge-amber">Locked</span>@endif</h2><span class="text-sm tabular-nums font-semibold">TZS {{ number_format($account->balance) }} of {{ number_format($account->goal_amount) }}</span></div>
        <div class="progress"><div class="progress-fill" style="width: {{ $share }}%; background: #1B7F52;"></div></div>
        <p class="text-sm text-gray-600 mt-3">{{ $share }}%{{ $account->goal_date ? ', to be ready by '.$account->goal_date->format('d M Y') : '' }}{{ $account->goalMonthly() ? '. TZS '.number_format($account->goalMonthly()).' a month gets there in time' : '' }}</p>
    </section>
@endif
<div class="grid xl:grid-cols-[minmax(0,1fr)_22rem] gap-4 items-start">
    <section class="card min-w-0">
        <div class="card-header"><h2 class="font-semibold">Latest transactions</h2><a href="{{ route('savings.transactions', $account) }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        @include('savings._transactions', ['transactions' => $transactions->take(15)])
    </section>
    <section class="card p-5">
        <h2 class="font-semibold mb-3">Rules of this account</h2>
        <dl class="text-sm divide-y divide-[#EDF0F9] [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-2.5 [&_dt]:text-gray-600 [&_dd]:font-medium [&_dd]:text-right">
            <div><dt>Interest</dt><dd>{{ (float) $product?->interest_rate }}% a year</dd></div>
            @if($owed && $owed['interest'] > 0)<div><dt>Earned, not given yet</dt><dd>TZS {{ number_format($owed['interest']) }}</dd></div>@endif
            <div><dt>Interest is added</dt><dd>{{ ucfirst($product?->interest_posting_frequency ?? '—') }}</dd></div>
            <div><dt>Balance needed to earn interest</dt><dd>{{ $limit($product?->min_balance_for_interest) }}</dd></div>
            <div><dt>Smallest deposit</dt><dd>{{ $limit($minimum) }}</dd></div>
            <div><dt>Smallest withdrawal</dt><dd>{{ $limit($product?->min_withdrawal) }}</dd></div>
            <div><dt>Most taken out in a day</dt><dd>{{ $limit($product?->max_withdrawal_per_day) }}</dd></div>
            <div><dt>Saves for</dt><dd>@if($canMove)<button type="button" class="text-[#4E5186] hover:underline" onclick="openModal('goalModal')">{{ $account->goal_name ?? 'Set a goal' }}</button>@else{{ $account->goal_name ?? 'No goal' }}@endif</dd></div>
            <div><dt>Locked in</dt><dd>{{ $locked ? 'Until '.$locked->format('d M Y') : 'No' }}</dd></div>
            @if(($behind = $account->guaranteed()) > 0)<div><dt>Behind loans</dt><dd>TZS {{ number_format($behind) }}<span class="block text-xs font-normal text-gray-600">Cannot be taken out until the loans are repaid</span></dd></div>@endif
            @if($account->held_amount > 0)<div><dt>Held</dt><dd>TZS {{ number_format($account->held_amount) }}<span class="block text-xs font-normal text-gray-600">{{ $account->held_reason }}</span></dd></div>@endif
            @if($account->overdraft_limit > 0)<div><dt>May go below zero</dt><dd>TZS {{ number_format($account->overdraft_limit) }}<span class="block text-xs font-normal text-gray-600">{{ (float) $product?->overdraft_rate }}% a year on those days</span></dd></div>@endif
            @if($others->isNotEmpty() || $account->interest_to_id)<div><dt>Interest goes to</dt><dd>@if($canMove)<button type="button" class="text-[#4E5186] hover:underline" onclick="openModal('interestToModal')">{{ $account->interestTo?->account_no ?? 'This account' }}</button>@else{{ $account->interestTo?->account_no ?? 'This account' }}@endif</dd></div>@endif
            @if($account->maturity_date)<div><dt>Matures</dt><dd>{{ $account->maturity_date->format('d M Y') }}</dd></div>@endif
        </dl>
    </section>
</div>

<div class="grid lg:grid-cols-2 gap-4 mt-4 items-start">
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Owners and signatures</h2>@if($account->status === 'Active' && auth()->user()->can('savings.hold'))<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('ownersModal')"><i class="ph ph-pencil-simple"></i> Change</button>@endif</div>
        <ul class="card-body divide-y divide-[#EDF0F9] text-sm">
            <li class="py-3 first:pt-0 flex items-center justify-between gap-3"><x-person :of="$account->client" :sub="$account->kind === 'minor' ? 'The child' : 'Owner'" /></li>
            @foreach($account->people as $one)<li class="py-3 flex items-center justify-between gap-3"><span><strong>{{ $one->full_name }}</strong><span class="block text-gray-600">{{ implode(', ', array_filter([\App\Models\SavingsPerson::ROLES[$one->role], $one->relationship, $one->phone, $one->id_number])) }}</span></span>@if($one->may_sign)<span class="badge badge-green">Signs</span>@endif</li>@endforeach
            @if($account->kind !== 'single')<li class="py-3 text-gray-600">{{ $account->signs_needed }} must sign for every withdrawal.</li>@endif
        </ul>
    </section>
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
        <div class="card-body grid sm:grid-cols-2 gap-3">
            <button type="button" class="kade-btn kade-btn-outline justify-start" {!! $paper('savings.opening_form', 'Account form') !!}><i class="ph ph-signature"></i> Account form</button>
            <button type="button" class="kade-btn kade-btn-outline justify-start" {!! $paper('savings.passbook', 'Passbook') !!}><i class="ph ph-notebook"></i> Passbook</button>
            <a href="{{ route('savings.transactions', $account) }}" class="kade-btn kade-btn-outline justify-start"><i class="ph ph-file-text"></i> Statement</a>
            <a href="{{ route('clients.show', $account->client_id) }}#papers" class="kade-btn kade-btn-outline justify-start"><i class="ph ph-folder-open"></i> Papers of the client</a>
        </div>
    </section>
</div>
<div class="mt-4">@include('partials.documents', ['kind' => 'savings', 'owner' => $account, 'title' => 'Signed papers of this account', 'types' => \App\Models\Document::SAVINGS_TYPES, 'canAdd' => auth()->user()->can('savings.transact'), 'canDelete' => auth()->user()->can('savings.hold')])</div>

@if($canMove)
    @foreach(['deposit' => ['Deposit', 'ph-arrow-down', 'Paid in', 'Balance now: TZS '.number_format($account->balance), $minimum], 'withdraw' => ['Withdraw', 'ph-arrow-up', 'Paid out in', 'Taken out today: TZS '.number_format($today), (float) $product?->min_withdrawal ?: 1]] as $action => [$title, $icon, $method, $about, $least])
        <x-modal id="{{ $action }}Modal" :icon="$icon" :title="$title" :subtitle="$about">
            <form action="{{ route('savings.'.$action, $account) }}" method="POST" class="space-y-4">
                @csrf
                <div><label class="form-label" for="{{ $action }}_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="{{ $action }}_amount" name="amount" min="{{ $least }}" step="1" required />
                    <p class="text-xs text-gray-600 mt-1">At least TZS {{ number_format($least) }}@if($action === 'withdraw' && (float) $product?->max_withdrawal_per_day > 0), at most TZS {{ number_format($product->max_withdrawal_per_day) }} a day @endif</p></div>
                @include('savings._money', ['id' => $action, 'label' => $method]) @if($action === 'withdraw') @include('savings._signed') @endif
                <div><label class="form-label" for="{{ $action }}_description">Note</label><x-form.input id="{{ $action }}_description" name="description" /></div>
                <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('{{ $action }}Modal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">{{ $title }}</button></div>
            </form>
        </x-modal>
    @endforeach

    <x-modal id="closeModalBox" icon="ph-x" title="Close account" subtitle="Everything is paid out, with the interest up to yesterday">
        <form action="{{ route('savings.close', $account) }}" method="POST" class="space-y-4">
            @csrf
            @if($locked && $account->balance > 0)<p class="text-sm text-red-700">These savings are locked in until {{ $locked->format('d M Y') }}, so the account cannot be closed before then.</p>@endif
            <dl class="text-sm divide-y divide-[#EDF0F9] [&>div]:flex [&>div]:justify-between [&>div]:py-2 [&_dt]:text-gray-600 [&_dd]:font-medium [&_dd]:tabular-nums">
                @foreach(array_filter(['Balance' => (float) $account->balance, 'Interest not given yet' => $owed['interest'], 'Tax on it' => -$owed['tax'], 'Interest on days below zero' => -$owed['overdraft'], 'Charges due' => -(float) $due->sum('amount')]) + ['Client gets' => $account->balance + $owed['interest'] - $owed['tax'] - $owed['overdraft'] - $due->sum('amount')] as $label => $amount)<div><dt>{{ $label }}</dt><dd>TZS {{ number_format($amount) }}</dd></div>@endforeach
            </dl>
            @include('savings._money', ['id' => 'close', 'label' => 'Paid out in']) @include('savings._signed')
            <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('closeModalBox')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-danger" @disabled($locked && $account->balance > 0)>Close account</button></div>
        </form>
    </x-modal>

    @if($charges->isNotEmpty())
        <x-modal id="chargeModal" icon="ph-receipt" title="Add charge" subtitle="Taken from the balance">
            <form action="{{ route('charges.apply') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="savings_account_id" value="{{ $account->id }}">
                <div><label class="form-label" for="charge_id">Charge <span class="req">*</span></label><x-form.select id="charge_id" name="charge_id" required>@foreach($charges as $charge)<option value="{{ $charge->id }}">{{ $charge->name }}, TZS {{ number_format($charge->amountOn((float) $account->balance)) }}</option>@endforeach</x-form.select></div>
                <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('chargeModal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Take charge</button></div>
            </form>
        </x-modal>
    @endif
@endif

@if($canMove && $loans->isNotEmpty())
    <x-modal id="loanModal" icon="ph-hand-coins" title="Pay a loan from savings" subtitle="No cash moves. Balance now: TZS {{ number_format($account->balance) }}">
        <form action="{{ route('savings.pay_loan', $account) }}" method="POST" class="space-y-4">
            @csrf
            <div><label class="form-label" for="loan_id">Loan <span class="req">*</span></label><x-form.select id="loan_id" name="loan_id" required>@foreach($loans as $loan)<option value="{{ $loan->id }}">{{ $loan->loan_no }}, TZS {{ number_format($loan->outstandingBalance) }} owed</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="loan_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="loan_amount" name="amount" min="1" max="{{ floor($account->balance) }}" step="1" required /></div>
            @include('savings._signed')
            <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('loanModal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Pay loan</button></div>
        </form>
    </x-modal>
@endif

@if($account->status === 'Active' && $product?->overdraft_max > 0 && auth()->user()->can('savings.overdraft'))
    <x-modal id="overdraftModal" icon="ph-trend-down" title="Overdraft" subtitle="{{ $product->name }} allows up to TZS {{ number_format($product->overdraft_max) }}, at {{ (float) $product->overdraft_rate }}% a year"><form action="{{ route('savings.overdraft', $account) }}" method="POST" class="space-y-4">@csrf
        <x-field label="How far below zero (TZS)" name="overdraft_limit" required hint="0 takes the overdraft away" :error="$errors->first('overdraft_limit')"><x-form.input type="number" id="overdraft_limit" name="overdraft_limit" min="{{ max(0, -$account->balance) }}" max="{{ (float) $product->overdraft_max }}" step="any" value="{{ (float) $account->overdraft_limit }}" required /></x-field>
        @include('insurer._buttons', ['modal' => 'overdraftModal', 'label' => 'Save'])</form></x-modal>
@endif
@if($canMove)
    <x-modal id="interestToModal" icon="ph-percent" title="Where interest goes"><form action="{{ route('savings.interest_to', $account) }}" method="POST" class="space-y-4">@csrf
        <x-field label="Account" name="interest_to_id"><x-form.select id="interest_to_id" name="interest_to_id"><option value="">This account</option>@foreach($others as $other)<option value="{{ $other->id }}" @selected($account->interest_to_id === $other->id)>{{ $other->account_no }}</option>@endforeach</x-form.select></x-field>
        @include('insurer._buttons', ['modal' => 'interestToModal', 'label' => 'Save'])</form></x-modal>
@endif
@if($due->isNotEmpty() && auth()->user()->can('savings.waive'))
    <x-modal id="waiveModal" icon="ph-receipt" title="Waive the charge"><form id="waiveForm" method="POST" class="space-y-4">@csrf<x-field label="Reason" name="reason" required><x-form.input id="waive_reason" name="reason" minlength="5" maxlength="255" required /></x-field>
        @include('insurer._buttons', ['modal' => 'waiveModal', 'label' => 'Waive'])</form></x-modal>
@endif

@if($canMove)
    <x-modal id="goalModal" icon="ph-target" title="What the client saves for" subtitle="Leave the first two empty to take the goal off"><form action="{{ route('savings.goal', $account) }}" method="POST" class="space-y-4">@csrf
        <x-field label="Goal" name="goal_name"><x-form.input id="goal_name" name="goal_name" maxlength="120" value="{{ old('goal_name', $account->goal_name) }}" placeholder="e.g. School fees" /></x-field>
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="goal_amount"><x-form.input type="number" id="goal_amount" name="goal_amount" min="1" step="any" value="{{ old('goal_amount', $account->goal_amount) }}" /></x-field>
        <x-field label="Ready by" name="goal_date"><x-form.input type="date" id="goal_date" name="goal_date" min="{{ today()->addDay()->toDateString() }}" value="{{ old('goal_date', $account->goal_date?->toDateString()) }}" /></x-field></div>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="goal_locked" value="1" class="rounded mt-0.5" @checked(old('goal_locked', $account->goal_locked))> The client asks that no money leaves before the amount or the day is reached</label>
        @include('insurer._buttons', ['modal' => 'goalModal', 'label' => 'Save'])</form></x-modal>
@endif
@if($account->status === 'Active' && auth()->user()->can('savings.hold'))
    @if($account->blocked)
        <x-modal id="unblockModal" icon="ph-lock-open" title="Take the block off" subtitle="A second person has to agree"><form action="{{ route('savings.unblock', $account) }}" method="POST" class="space-y-4">@csrf
            <x-field label="Reason" name="reason" required><x-form.input id="unblock_reason" name="reason" minlength="5" maxlength="255" required placeholder="e.g. The court ended its order" /></x-field>
            @include('insurer._buttons', ['modal' => 'unblockModal', 'label' => 'Unblock'])</form></x-modal>
    @else
        <x-modal id="blockModal" icon="ph-prohibit" title="Block the account" subtitle="Interest is still counted while it is blocked"><form action="{{ route('savings.block', $account) }}" method="POST" class="space-y-4">@csrf
            <x-field label="What is blocked" name="blocked" required><x-form.select id="blocked" name="blocked" required>@foreach(\App\Models\SavingsAccount::BLOCKS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Reason" name="block_reason" required><x-form.input id="block_reason" name="block_reason" minlength="5" maxlength="255" required placeholder="e.g. Order of the court no. 12 of 2027" /></x-field>
            @include('insurer._buttons', ['modal' => 'blockModal', 'label' => 'Block'])</form></x-modal>
    @endif
@endif
@can('savings.hold')
    <x-modal id="holdModal" icon="ph-lock-simple" title="Hold savings" subtitle="Held money cannot be taken out, but it can still pay a loan">
        <form action="{{ route('savings.hold', $account) }}" method="POST" class="space-y-4">
            @csrf
            <div><label class="form-label" for="held_amount">Amount to hold (TZS) <span class="req">*</span></label><x-form.input type="number" id="held_amount" name="held_amount" min="0" max="{{ $account->balance }}" step="1" value="{{ (float) $account->held_amount }}" required /><p class="text-xs text-gray-600 mt-1">Type 0 to free it.</p></div>
            <div><label class="form-label" for="held_reason">Reason</label><x-form.input id="held_reason" name="held_reason" value="{{ $account->held_reason }}" placeholder="e.g. Security for loan LN-00012" /></div>
            <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('holdModal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
        </form>
    </x-modal>
@endcan

@can('savings.reverse')
    <x-modal id="reverseModal" icon="ph-arrow-counter-clockwise" title="Reverse a transaction" subtitle="The opposite movement is recorded today, in the account and in the books">
        <form method="POST" class="space-y-4" id="reverseForm">
            @csrf
            <p class="text-sm">Reversing <strong id="reverseWhat"></strong></p>
            <div><label class="form-label" for="reversal_reason">Reason <span class="req">*</span></label><x-form.input id="reversal_reason" name="reversal_reason" required minlength="5" placeholder="e.g. Typed on the wrong account" /></div>
            <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('reverseModal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Reverse</button></div>
        </form>
    </x-modal>
    @push('scripts')
    <script>
        document.querySelectorAll('.js-reverse').forEach(button => button.addEventListener('click', () => {
            document.getElementById('reverseForm').action = button.dataset.url;
            document.getElementById('reverseWhat').textContent = button.dataset.what;
            openModal('reverseModal');
        }));
    </script>
    @endpush
@endcan
@if($account->status === 'Active' && auth()->user()->can('savings.hold'))
    <x-modal id="ownersModal" size="lg" icon="ph-users" title="Owners and signatures"><form action="{{ route('savings.owners', $account) }}" method="POST" class="space-y-5">@csrf
        @include('savings._owners')
        @include('insurer._buttons', ['modal' => 'ownersModal', 'label' => 'Save'])</form></x-modal>
@endif
<div class="mt-6"><x-extra-forms kind="savings" :record="$account" /></div>
@endsection
