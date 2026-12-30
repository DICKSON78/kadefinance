@extends('layouts.app')

@section('title', 'Account ' . $account->account_no . ' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $product = $account->product;
    $transactions = $account->transactions;
    $today = $transactions->whereIn('type', ['Withdrawal', 'Transfer_Out'])->where('created_at', '>=', today())->sum('amount');
    $locked = $account->lockedUntil();
    $limit = fn ($amount) => (float) $amount > 0 ? 'TZS '.number_format($amount) : 'None';
    $canMove = $account->status === 'Active' && auth()->user()->can('savings.transact');
    $minimum = max(500, (float) $product?->min_deposit);
@endphp

<div class="flex flex-wrap items-center justify-between gap-2 mb-4 no-print">
    <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('savings.transactions', $account) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-text"></i> Statement</a>
        @if($account->status === 'Active' && auth()->user()->can('savings.hold'))<button type="button" onclick="openModal('holdModal')" class="kade-btn kade-btn-outline"><i class="ph ph-lock-simple"></i> Hold</button>@endif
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

<div class="hero-card mb-4">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar"><i class="ph ph-piggy-bank"></i></div>
        <div class="flex-1 min-w-0">
            <h1 class="hero-title">{{ $account->client?->full_name ?? $account->account_no }}</h1>
            <div class="hero-meta">
                <span><i class="ph ph-hash"></i> {{ $account->account_no }}</span>
                <span><i class="ph ph-package"></i> {{ $product?->name ?? '—' }}</span>
                <span><i class="ph ph-phone"></i> {{ $account->client?->phone ?? '—' }}</span>
                <span><i class="ph ph-calendar-blank"></i> Opened {{ $account->opened_at?->format('d M Y') }}</span>
            </div>
        </div>
        @if($account->is_dormant)<span class="badge badge-amber">Dormant since {{ $account->dormant_date?->format('d M Y') }}</span>@endif
        <span class="badge badge-{{ ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red', 'Unclaimed' => 'amber'][$account->status] ?? 'gray' }}">{{ $account->status }}</span>
    </div>
</div>

@if($account->status === 'Unclaimed')<div class="notice notice-warning mb-4"><i class="ph ph-clock-countdown"></i><span>Nobody used this account for years, so TZS {{ number_format($account->unclaimed_amount) }} moved to unclaimed savings on {{ $account->unclaimed_on?->format('d M Y') }}. It still belongs to the client.</span></div>@endif
@if($due->isNotEmpty())
    <section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Charges due</h2><span class="text-xs text-gray-600">Taken as soon as there is money</span></div><div class="overflow-x-auto"><table class="kade-table"><tbody>
        @foreach($due as $one)<tr><td>{{ $one->charge?->name }}<span class="block text-xs text-gray-600">Since {{ $one->due_on?->format('d M Y') }}</span></td><td class="text-right tabular-nums font-semibold">TZS {{ number_format($one->amount) }}</td><td class="text-right">@can('savings.waive')<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="document.getElementById('waiveForm').action = '{{ route('savings.charges.waive', $one) }}'; openModal('waiveModal')">Waive</button>@endcan</td></tr>@endforeach
    </tbody></table></div></section>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-wallet" label="Balance" value="TZS {{ number_format($account->balance) }}" :hint2="$locked ? 'Locked in until '.$locked->format('d M Y') : ($account->held_amount > 0 ? 'TZS '.number_format($account->held_amount).' of it is held' : 'All of it is free')" />
    <x-stat-card icon="ph-arrow-down" label="Paid in" :value="Money::short($transactions->where('type', 'Deposit')->whereNull('reversed_at')->sum('amount'))" hint2="All deposits" />
    <x-stat-card icon="ph-arrow-up" label="Taken out" :value="Money::short($transactions->where('type', 'Withdrawal')->whereNull('reversed_at')->sum('amount'))" hint2="All withdrawals" />
    <x-stat-card icon="ph-percent" label="Interest earned" :value="Money::short($transactions->where('type', 'Interest')->sum('amount'))" hint2="Paid into this account" />
</div>

<div class="grid xl:grid-cols-[minmax(0,1fr)_22rem] gap-4 items-start">
    <section class="card min-w-0">
        <div class="card-header"><h2 class="font-semibold">Latest transactions</h2><a href="{{ route('savings.transactions', $account) }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        @include('savings._transactions', ['transactions' => $transactions->take(15)])
    </section>
    <section class="card p-5">
        <h2 class="font-semibold mb-3">Rules of this account</h2>
        <dl class="text-sm divide-y divide-[#EDF0F9] [&>div]:flex [&>div]:justify-between [&>div]:gap-4 [&>div]:py-2.5 [&_dt]:text-gray-600 [&_dd]:font-medium [&_dd]:text-right">
            <div><dt>Interest</dt><dd>{{ (float) $account->interest_rate }}% a year</dd></div>
            <div><dt>Interest is added</dt><dd>{{ ucfirst($product?->interest_posting_frequency ?? '—') }}</dd></div>
            <div><dt>Balance needed to earn interest</dt><dd>{{ $limit($product?->min_balance_for_interest) }}</dd></div>
            <div><dt>Smallest deposit</dt><dd>{{ $limit($minimum) }}</dd></div>
            <div><dt>Smallest withdrawal</dt><dd>{{ $limit($product?->min_withdrawal) }}</dd></div>
            <div><dt>Most taken out in a day</dt><dd>{{ $limit($product?->max_withdrawal_per_day) }}</dd></div>
            <div><dt>Locked in</dt><dd>{{ $locked ? 'Until '.$locked->format('d M Y') : 'No' }}</dd></div>
            @if(($behind = $account->guaranteed()) > 0)<div><dt>Behind loans</dt><dd>TZS {{ number_format($behind) }}<span class="block text-xs font-normal text-gray-600">Cannot be taken out until the loans are repaid</span></dd></div>@endif
            @if($account->held_amount > 0)<div><dt>Held</dt><dd>TZS {{ number_format($account->held_amount) }}<span class="block text-xs font-normal text-gray-600">{{ $account->held_reason }}</span></dd></div>@endif
            @if($account->overdraft_limit > 0)<div><dt>May go below zero</dt><dd>TZS {{ number_format($account->overdraft_limit) }}<span class="block text-xs font-normal text-gray-600">{{ (float) $product?->overdraft_rate }}% a year on those days</span></dd></div>@endif
            @if($others->isNotEmpty() || $account->interest_to_id)<div><dt>Interest goes to</dt><dd>@if($canMove)<button type="button" class="text-[#4E5186] hover:underline" onclick="openModal('interestToModal')">{{ $account->interestTo?->account_no ?? 'This account' }}</button>@else{{ $account->interestTo?->account_no ?? 'This account' }}@endif</dd></div>@endif
            @if($account->maturity_date)<div><dt>Matures</dt><dd>{{ $account->maturity_date->format('d M Y') }}</dd></div>@endif
        </dl>
    </section>
</div>

@if($canMove)
    @foreach(['deposit' => ['Deposit', 'ph-arrow-down', 'Paid in', 'Balance now: TZS '.number_format($account->balance), $minimum], 'withdraw' => ['Withdraw', 'ph-arrow-up', 'Paid out in', 'Taken out today: TZS '.number_format($today), (float) $product?->min_withdrawal ?: 1]] as $action => [$title, $icon, $method, $about, $least])
        <x-modal id="{{ $action }}Modal" :icon="$icon" :title="$title" :subtitle="$about">
            <form action="{{ route('savings.'.$action, $account) }}" method="POST" class="space-y-4">
                @csrf
                <div><label class="form-label" for="{{ $action }}_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="{{ $action }}_amount" name="amount" min="{{ $least }}" step="1" required />
                    <p class="text-xs text-gray-600 mt-1">At least TZS {{ number_format($least) }}@if($action === 'withdraw' && (float) $product?->max_withdrawal_per_day > 0), at most TZS {{ number_format($product->max_withdrawal_per_day) }} a day @endif</p></div>
                <div><label class="form-label" for="{{ $action }}_method">{{ $method }} <span class="req">*</span></label><x-form.select id="{{ $action }}_method" name="payment_method" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
                <div><label class="form-label" for="{{ $action }}_description">Note</label><x-form.input id="{{ $action }}_description" name="description" /></div>
                <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('{{ $action }}Modal')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">{{ $title }}</button></div>
            </form>
        </x-modal>
    @endforeach

    <x-modal id="closeModalBox" icon="ph-x" title="Close account" subtitle="The whole balance of TZS {{ number_format($account->balance) }} is paid out">
        <form action="{{ route('savings.close', $account) }}" method="POST" class="space-y-4">
            @csrf
            @if($locked && $account->balance > 0)<p class="text-sm text-red-700">These savings are locked in until {{ $locked->format('d M Y') }}, so the account cannot be closed before then.</p>@endif
            <div><label class="form-label" for="close_method">Paid out in <span class="req">*</span></label><x-form.select id="close_method" name="payment_method" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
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
<div class="mt-6"><x-extra-forms kind="savings" :record="$account" /></div>
@endsection
