@extends('layouts.app')

@section('title', 'Savings - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $months = $trends->pluck('month');
@endphp
<x-dashboard title="Savings">
    <x-slot:actions>
        @can('savings.transact')
            <a href="{{ route('savings.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Open account</a>
        @endcan
    </x-slot:actions>

    <x-slot:figures>
        <x-stat-card icon="ph-piggy-bank" label="Savings held" :value="Money::short($stats['total_balance'])" hint2="In active accounts" :href="route('savings.index')" />
        <x-stat-card icon="ph-identification-card" label="Accounts" :value="number_format($stats['total_accounts'])" hint2="Active" :href="route('savings.index')" />
        <x-stat-card icon="ph-arrow-down" label="Deposits" :value="Money::short($trends->last()->deposits)" hint2="This month" />
        <x-stat-card icon="ph-arrow-up" label="Withdrawals" :value="Money::short($trends->last()->withdrawals)" hint2="This month" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Money deposited" :total="Money::short($trends->sum('deposits'))" :labels="$months" :values="$trends->pluck('deposits')" />
        <x-chart-card title="Money withdrawn" :total="Money::short($trends->sum('withdrawals'))" type="line" color="#F69872" :labels="$months" :values="$trends->pluck('withdrawals')" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Average balance" :value="Money::short($stats['avg_balance'])" caption="Per active account" />
        <x-figure-card title="Interest paid" :value="Money::short($stats['interest_posted'])" caption="Posted to savers so far" />
        <x-start-card :items="[
            ['Open a savings account', route('savings.create'), 'savings.transact'],
            ['Post interest', route('savings.post_interest'), 'savings.interest'],
            ['See interest history', route('savings.interest_history'), 'savings.interest'],
            ['See fixed deposits', route('savings.fixed_deposits'), 'savings.view'],
        ]" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Recent transactions</h2><a href="{{ route('savings.index') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View accounts</a></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recent as $t)
                <tr>
                    <td class="text-gray-500">{{ $t->created_at?->format('d/m/Y') }}</td>
                    <td>
                        @if($t->account)
                            <a href="{{ route('savings.show', $t->account) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $t->account->account_no }}</a>
                        @endif
                    </td>
                    <td>
                        {{ $t->account?->client?->full_name ?? '—' }}
                    </td>
                    <td>
                        @php
                            $badge = ['Deposit' => 'green', 'Withdrawal' => 'red', 'Interest' => 'blue', 'Transfer_In' => 'amber', 'Transfer_Out' => 'amber'];
                        @endphp
                        <span class="badge badge-{{ $badge[$t->type] ?? 'gray' }}">{{ $t->name() }}</span>
                    </td>
                    <td class="text-right tabular-nums font-semibold {{ $t->isCredit() ? 'text-emerald-600' : 'text-red-600' }}">TZS {{ number_format($t->amount) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5">
                        <x-empty icon="ph-receipt" title="No recent transactions" subtitle="Transactions will appear here as they are recorded." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>

    @if($liquidity || $isTierTwo || $compulsory->isNotEmpty())
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">What the law asks</h2>@if($isTierTwo && auth()->user()->can('savings.products'))<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('licenceModal')">{{ $licence ? 'Permission '.$licence : 'Write a permission' }}</button>@endif</div>
            <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Rule</th><th class="text-right">Have</th><th class="text-right">Need</th><th>Status</th></tr></thead><tbody>
                @if($liquidity)<tr><td class="min-w-56"><strong>Money at hand, 15% of what savers have</strong><span class="block text-xs text-gray-600">Cash, bank and phone. Bank loans are not counted in</span></td><td class="text-right tabular-nums whitespace-nowrap">{{ $liquidity['pct'] === null ? '—' : $liquidity['pct'].'%' }}</td><td class="text-right tabular-nums">15%</td><td>@if($liquidity['needed'] > 0)<span class="badge badge-red">TZS {{ number_format($liquidity['needed']) }} short</span>@else<span class="badge badge-green">Enough</span>@endif</td></tr>@endif
                @if($isTierTwo)<tr><td class="min-w-56"><strong>No deposits from the public</strong><span class="block text-xs text-gray-600">Tier 2 takes only compulsory savings, unless the Bank of Tanzania permits it</span></td><td class="text-right">{{ $licence ? 'Permitted' : 'Compulsory only' }}</td><td></td><td><span class="badge badge-green">Kept by the system</span></td></tr>@endif
                @foreach($compulsory as $row)<tr><td class="min-w-56"><strong>{{ $row['product']->name }} in a bank account of its own</strong><span class="block text-xs text-gray-600">{{ $row['bank']?->name ?? 'No bank account was chosen on the product' }}</span></td><td class="text-right tabular-nums whitespace-nowrap">TZS {{ number_format($row['held']) }}</td><td class="text-right tabular-nums whitespace-nowrap">TZS {{ number_format($row['owed']) }}</td><td>@if($row['short'] > 0)<span class="badge badge-red">TZS {{ number_format($row['short']) }} missing</span>@else<span class="badge badge-green">All there</span>@endif</td></tr>@endforeach
            </tbody></table></div>
        </section>
    @endif
    @if($toGiveBack->isNotEmpty())
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Loans are paid, give these savings back</h2></div>
            <div class="overflow-x-auto"><table class="kade-table"><tbody>@foreach($toGiveBack->take(10) as $one)<tr><td><x-person :of="$one->client" :sub="$one->account_no" /></td><td class="text-right tabular-nums font-semibold">TZS {{ number_format($one->balance) }}</td><td class="text-right"><a href="{{ route('savings.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>@endforeach</tbody></table></div>
        </section>
    @endif
    @if($isTierTwo && auth()->user()->can('savings.products'))
        <x-modal id="licenceModal" icon="ph-scales" title="Permission to take deposits" subtitle="The letter of the Bank of Tanzania"><form method="POST" action="{{ route('savings.licence') }}" class="space-y-4">@csrf
            <x-field label="Number of the letter" name="deposit_licence" hint="Leave empty if there is none"><x-form.input id="deposit_licence" name="deposit_licence" maxlength="100" value="{{ $licence }}" /></x-field>
            @include('insurer._buttons', ['modal' => 'licenceModal', 'label' => 'Save'])</form></x-modal>
    @endif

    <x-slot:rail>
        <x-rail-figures title="Money held for savers" :rows="[
            ['ph-piggy-bank', '#2E7D5B', Money::short($stats['total_balance']), 'Savings accounts'],
            ['ph-lock-simple', '#5F6299', Money::short($termDeposits), 'Fixed and recurring deposits'],
        ]" />
        @can('savings.products')
            <section class="card p-5"><h2 class="font-semibold mb-2">Messages to savers</h2><p class="text-sm text-gray-600 mb-3">Notices the law asks for are {{ $notices }}. Movements: {{ ['off' => 'none', 'out' => 'money that leaves', 'all' => 'every movement'][$alerts] }}. Monthly statements by email are {{ $statements }}.</p><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('messagesModal')"><i class="ph ph-chat-text"></i> Change</button></section>
            <x-modal id="messagesModal" icon="ph-chat-text" title="Messages to savers" subtitle="Sent by SMS, or by email to those without a phone"><form method="POST" action="{{ route('savings.messages') }}" class="space-y-4">@csrf
                <x-field label="Notices the law asks for" name="savings_notices" hint="New rates and fees, an account that sleeps, a deposit that ends, a missed contribution"><x-form.select id="savings_notices" name="savings_notices"><option value="on" @selected($notices === 'on')>Sent by the system</option><option value="off" @selected($notices === 'off')>We tell savers ourselves</option></x-form.select></x-field>
                <x-field label="Movements on the account" name="savings_alerts" hint="Every message uses your SMS credit"><x-form.select id="savings_alerts" name="savings_alerts"><option value="off" @selected($alerts === 'off')>No message</option><option value="out" @selected($alerts === 'out')>When money leaves</option><option value="all" @selected($alerts === 'all')>Every deposit and withdrawal</option></x-form.select></x-field>
                <x-field label="Monthly statements" name="savings_statements" hint="Sent by email in the first days of each month to savers who have an email address"><x-form.select id="savings_statements" name="savings_statements"><option value="off" @selected($statements === 'off')>Not sent</option><option value="on" @selected($statements === 'on')>Sent by email</option></x-form.select></x-field>
                @include('insurer._buttons', ['modal' => 'messagesModal', 'label' => 'Save'])</form></x-modal>
        @endcan
        <x-rail-counts title="To look at" :rows="[
            ['Inactive for five months', number_format($inactive), route('savings.index', ['sleep' => 'inactive'])],
            ['Dormant accounts', number_format($asleep), route('savings.index', ['sleep' => 'dormant'])],
            ['Fixed deposits ending in 30 days', number_format($endingSoon), route('savings.fixed_deposits')],
            ['Recurring deposits running late', number_format($lateContributions), route('savings.recurring_deposits')],
        ]" />
        <x-rail-counts title="Accounts by product" :rows="$byProduct->map(fn ($row) => [$row->product?->name ?? 'No product', number_format($row->accounts), $row->product ? route('savings.products.show', $row->product) : null])">No active accounts yet.</x-rail-counts>
        <x-donut-card title="Locked in" :percent="$lockedRatio" :caption="$lockedRatio === null ? 'No money held yet' : 'of savers\' money is in term deposits'" />
    </x-slot:rail>
</x-dashboard>
@endsection
