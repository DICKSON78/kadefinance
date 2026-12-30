@extends('layouts.app')

@section('title', (isset($heading) ? 'Dashboard' : 'Lending overview').' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $months = $monthlyCollections->keys()->map(fn ($month) => \Carbon\Carbon::createFromFormat('!Y-m', $month)->format('M'));
    $count = fn (string ...$statuses) => (int) collect($statuses)->sum(fn ($status) => $loanStatuses[$status] ?? 0);
    $lent = $monthlyDisbursements->sum();
    $collected = $monthlyCollections->sum();
    $reports = isset($apps['reports']);
@endphp
<x-dashboard :title="$heading ?? 'Lending'">
    <x-slot:figures>
        <x-stat-card icon="ph-briefcase" label="Portfolio" :value="Money::short($portfolioOutstanding)" :hint2="'Outstanding on '.number_format($totalActiveLoans).' loans'" :href="route('loans.active')" />
        <x-stat-card icon="ph-money-wavy" label="Collected" :value="Money::short($collectionsThisMonth)" hint2="This month" :href="route('loans.repayments')" />
        <x-stat-card icon="ph-hand-deposit" label="Disbursed" :value="Money::short($loanDisbursedThisMonth)" hint2="This month" :href="route('loans.disbursements')" />
        <x-stat-card icon="ph-piggy-bank" label="Savings" :value="Money::short($totalSavings)" :hint2="number_format($activeSavingsAccounts).' active accounts'" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Money lent" :total="Money::short($lent)" :labels="$months" :values="$monthlyDisbursements" />
        <x-chart-card title="Money collected" :total="Money::short($collected)" type="line" color="#F69872" :labels="$months" :values="$monthlyCollections" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Applications" :value="number_format($count('Pending', 'Approved_Level1'))" caption="Waiting for a decision" :href="route('loans.applications')" />
        <x-figure-card title="Due in 7 days" :value="Money::short($dueThisWeek)" caption="Installments, today included" />
        <x-start-card :items="array_filter([
            ['Register a borrower', route('clients.create'), 'clients.manage'],
            ['New loan application', route('loans.create'), 'loans.apply'],
            isset($apps['savings']) ? ['Open a savings account', route('savings.create'), 'savings.transact'] : null,
            ['Record a repayment', route('loans.active'), 'loans.repay'],
        ])" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Recent loans</h2><a href="{{ route('loans.index') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Client</th>
                    <th class="text-right">Amount</th>
                    <th>Product</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentLoans as $loan)
                <tr>
                    <td class="font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</td>
                    <td>{{ $loan->client?->full_name ?? $loan->client_id }}</td>
                    <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                    <td>{{ $loan->product?->name }}</td>
                    <td>
                        @php
                            $map = ['Pending'=>'amber','Approved_Level1'=>'blue','Approved'=>'blue','Disbursed'=>'brand','Active'=>'green','Rejected'=>'red','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray'];
                            $cls = $map[$loan->status] ?? 'gray';
                        @endphp
                        <span class="badge badge-{{ $cls }}">{{ str_replace('_',' ',$loan->status) }}</span>
                    </td>
                    <td class="text-gray-500">{{ $loan->created_at?->format('d M Y') }}</td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-8 text-gray-400">No loans yet</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <x-slot:rail>
        <x-rail-figures title="Clients and deposits" :rows="[
            ['ph-users-three', '#5F6299', number_format($totalClients), 'Borrowers'],
            ['ph-lock-simple', '#4E5186', Money::short($termDeposits), 'Term deposits'],
        ]" />
        <x-rail-counts title="Loan status" :rows="[
            ['Pending', number_format($count('Pending', 'Approved_Level1')), route('loans.pending')],
            ['To disburse', number_format($count('Approved')), route('loans.index', ['status' => 'Approved'])],
            ['Active', number_format($totalActiveLoans), route('loans.active')],
            ['Completed', number_format($count('Paid')), route('loans.completed')],
        ]" />
        <x-donut-card title="Portfolio at risk" :percent="$parRatio" caption="of the portfolio is on loans in arrears">
            <dl class="grid grid-cols-4 gap-1.5 mt-4">
            @foreach($arrears as $days => $amount)
                <div class="bg-[#EDF0F9] rounded-lg py-2">
                    <dd class="text-sm font-medium">{{ $portfolioOutstanding > 0 ? round($amount / $portfolioOutstanding * 100) : 0 }}%</dd>
                    <dt class="text-[11px] text-gray-500">{{ $days }} d</dt>
                </div>
            @endforeach
        </dl>
            @if($reports)
                <a href="{{ route('reports.par_aging') }}" class="kade-btn kade-btn-outline w-full mt-4">PAR aging report</a>
            @endif
        </x-donut-card>
    </x-slot:rail>
</x-dashboard>
@endsection
