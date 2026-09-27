@extends('layouts.app')

@section('title', 'Client - ' . $client->full_name)

@section('content')
<x-page-head icon="fa-user-circle" title="{{ $client->full_name }}" subtitle="{{ $client->client_no }} · <a href='{{ route('clients.index') }}' class='hover:underline' style='color:#800020;'>Clients</a>">
    <x-slot:actions>
        <a href="{{ route('loans.create', ['client_id' => $client->id]) }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-money-bill-wave"></i>
            <span>Issue Loan</span>
        </a>
        <a href="{{ route('clients.edit', $client) }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-pen"></i>
            <span>Edit</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<div class="hero-card mb-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar">{{ strtoupper(mb_substr($client->first_name, 0, 1)) }}{{ strtoupper(mb_substr($client->last_name, 0, 1)) }}</div>
        <div class="flex-1">
            <p class="hero-subtitle mb-1">{{ strtoupper($client->occupation ?? 'CLIENT') }}</p>
            <h2 class="hero-title">{{ $client->full_name }}</h2>
            <div class="hero-meta">
                <span><i class="fas fa-hashtag"></i> {{ $client->client_no }}</span>
                <span><i class="fas fa-phone"></i> {{ $client->phone }}{{ $client->phone2 ? ' / ' . $client->phone2 : '' }}</span>
                <span><i class="fas fa-envelope"></i> {{ $client->email ?? '—' }}</span>
                <span><i class="fas fa-map-marker-alt"></i> {{ $client->region?->name }}, {{ $client->district?->name }}</span>
            </div>
        </div>
        <div class="hero-actions flex items-center gap-2">
            <span class="badge {{ $client->is_active ? 'badge-green' : 'badge-gray' }}">
                {{ $client->is_active ? 'Active' : 'Inactive' }}
            </span>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <x-stat-card icon="fa-file-invoice-dollar" tone="brand" label="Total Loans" value="TZS {{ number_format($totalLoans) }}" />
    <x-stat-card icon="fa-exclamation-triangle" tone="red" label="Outstanding Balance" value="TZS {{ number_format($outstanding) }}" />
    <x-stat-card icon="fa-piggy-bank" tone="green" label="Total Savings" value="TZS {{ number_format($client->savingsAccounts->sum('balance')) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Personal info & groups -->
    <div class="lg:col-span-1 space-y-6">
        <x-section icon="fa-id-card" title="Personal Information" subtitle="Profile and identification details">
            <x-show-row icon="fa-phone" tone="green" label="Phone" value="{{ $client->phone }}{{ $client->phone2 ? ' / ' . $client->phone2 : '' }}" />
            <x-show-row icon="fa-envelope" tone="blue" label="Email" value="{{ $client->email ?? '—' }}" />
            <x-show-row icon="fa-map-marker-alt" tone="brand" label="Address" value="{{ $client->region?->name }}, {{ $client->district?->name }}" />
            <x-show-row icon="fa-id-card" tone="gold" label="ID" value="{{ $client->id_type ?? '—' }}: {{ $client->id_number ?? '—' }}" />
            <x-show-row icon="fa-birthday-cake" tone="purple" label="Date of Birth" value="{{ $client->date_of_birth?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="fa-building" tone="gray" label="Branch" value="{{ $client->branch?->name ?? '—' }}" />
        </x-section>

        <x-section icon="fa-vault" title="Financial Assessment" subtitle="BOT Regulation 38 capacity indicators">
            <x-show-row icon="fa-ring" tone="brand" label="Marital Status" value="{{ $client->marital_status ?? '—' }}" />
            <x-show-row icon="fa-users" tone="blue" label="Dependents" value="{{ $client->dependents ? $client->dependents . ' person(s)' : '—' }}" />
            <x-show-row icon="fa-coins" tone="green" label="Monthly Income" value="{{ $client->monthly_income ? 'TZS ' . number_format($client->monthly_income) : '—' }}" />
            <x-show-row icon="fa-receipt" tone="red" label="Monthly Expenses" value="{{ $client->monthly_expenses ? 'TZS ' . number_format($client->monthly_expenses) : '—' }}" />
            <x-show-row icon="fa-warehouse" tone="gold" label="Estimated Assets" value="{{ $client->estimated_assets ? 'TZS ' . number_format($client->estimated_assets) : '—' }}" />
            <x-show-row icon="fa-list-ul" tone="purple" label="Other Loans" value="{{ $client->other_loan_details ?? '—' }}" />
            <x-show-row icon="fa-eye" tone="{{ $client->is_pep ? 'red' : 'gray' }}" label="PEP Status" value="{{ $client->is_pep ? 'PEP — enhanced due diligence' : 'Not a PEP' }}" />
            <x-show-row icon="fa-file-signature" tone="{{ $client->consent_shared ? 'green' : 'gray' }}" label="Data-Sharing Consent" value="{{ $client->consent_shared ? 'Consented ' . ($client->consent_date?->format('d M Y') ?? '') : 'Not consented' }}" />
        </x-section>

        <x-section icon="fa-users" title="Groups & Centers" subtitle="Memberships held by this client">
            <p class="text-xs font-medium text-gray-400 mb-2">GROUPS</p>
            @forelse($client->groups as $group)
                <a href="{{ route('clients.groups.show', $group) }}" class="block mb-2 p-3 rounded-lg border border-gray-200 hover:border-[#800020] transition-colors">
                    <p class="text-sm font-semibold text-gray-900">{{ $group->name }}</p>
                    <p class="text-xs text-gray-400">{{ $group->group_no }}</p>
                </a>
            @empty
                <p class="text-sm text-gray-400">No groups</p>
            @endforelse
            <p class="text-xs font-medium text-gray-400 mb-2 mt-4">CENTERS</p>
            @forelse($client->centers as $center)
                <a href="#" class="block mb-2 p-3 rounded-lg border border-gray-200 hover:border-[#800020] transition-colors">
                    <p class="text-sm font-semibold text-gray-900">{{ $center->name }}</p>
                </a>
            @empty
                <p class="text-sm text-gray-400">No centers</p>
            @endforelse
        </x-section>
    </div>

    <!-- Financial overview -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Loans -->
        <x-data-card title="Loans" :count="$client->loans->count()">
            <x-slot:actions>
                <a href="{{ route('loans.create', ['client_id' => $client->id]) }}" class="kade-btn kade-btn-primary kade-btn-sm">Add</a>
            </x-slot:actions>

            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th class="text-right">Amount</th>
                        <th>Payment Date</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($client->loans as $loan)
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $loan->loan_no }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                        <td class="text-gray-500">{{ $loan->next_payment_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            @php
                                $map = ['Pending'=>'amber','Approved_Level1'=>'blue','Approved'=>'blue','Disbursed'=>'brand','Active'=>'green','Rejected'=>'red','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray'];
                            @endphp
                            <span class="badge badge-{{ $map[$loan->status] ?? 'gray' }}">{{ str_replace('_', ' ', $loan->status) }}</span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('loans.show', $loan) }}"
                                   class="kade-icon-btn kade-icon-btn-brand" title="View">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="fa-money-bill-wave" title="No loans recorded yet" subtitle="Loans will appear here once issued." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </x-data-card>

        <!-- Savings accounts -->
        <x-data-card title="Savings Accounts" :count="$client->savingsAccounts->count()">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Number</th>
                        <th>Product</th>
                        <th class="text-right">Balance</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($client->savingsAccounts as $account)
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $account->account_no }}</td>
                        <td>{{ $account->product?->name }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($account->balance) }}</td>
                        <td><span class="badge badge-green">{{ $account->status }}</span></td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <a href="{{ route('savings.show', $account) }}"
                                   class="kade-icon-btn kade-icon-btn-brand" title="View">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="fa-piggy-bank" title="No savings accounts" subtitle="Savings accounts will appear here once opened." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </x-data-card>

        <!-- Deposits -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <x-section icon="fa-clock" title="Fixed Deposits" subtitle="Client fixed deposit products">
                <div class="space-y-2">
                    @forelse($client->fixedDeposits as $dep)
                        <div class="flex justify-between items-center p-3 rounded-lg bg-gray-50">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">TZS {{ number_format($dep->principal_amount) }}</p>
                                <p class="text-xs text-gray-400">{{ $dep->status }}</p>
                            </div>
                            <a href="{{ route('savings.fixed_deposits.show', $dep) }}" class="text-xs font-semibold" style="color:#800020;">View</a>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">None</p>
                    @endforelse
                </div>
            </x-section>

            <x-section icon="fa-rotate" title="Recurring Deposits" subtitle="Client recurring deposit products">
                <div class="space-y-2">
                    @forelse($client->recurringDeposits as $dep)
                        <div class="flex justify-between items-center p-3 rounded-lg bg-gray-50">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">TZS {{ number_format($dep->balance) }}</p>
                                <p class="text-xs text-gray-400">{{ $dep->status }}</p>
                            </div>
                            <a href="{{ route('savings.recurring_deposits.show', $dep) }}" class="text-xs font-semibold" style="color:#800020;">View</a>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">None</p>
                    @endforelse
                </div>
            </x-section>
        </div>
    </div>
</div>
@endsection