@extends('layouts.app')

@section('title', 'Loan Fund - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-coins" title="Loan Fund" subtitle="Capital available for lending">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('accountModal')">
            <i class="fas fa-plus"></i>
            <span>New Account</span>
        </button>
        <a href="{{ route('accounting.loan_fund.history') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-history"></i>
            <span>History</span>
        </a>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    <!-- Stats -->
    <div class="grid grid-cols-1 xs:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
        <x-stat-card icon="fa-arrow-down" tone="green" label="Total Deposited" value="TZS {{ number_format($stats['total_fund']) }}" hint2="Capital injected" />
        <x-stat-card icon="fa-arrow-up" tone="red" label="Total Withdrawals" value="TZS {{ number_format($stats['total_withdrawals']) }}" hint2="Funds removed" />
        <x-stat-card icon="fa-hand-holding-usd" tone="brand" label="Total Disbursed" value="TZS {{ number_format($stats['total_disbursed']) }}" hint2="Out in loans" />
        <x-stat-card icon="fa-wallet" tone="blue" label="Account Balance" value="TZS {{ number_format($stats['account_balance']) }}" hint2="Held in cash accounts" />
        <x-stat-card icon="fa-hand-holding-dollar" tone="gold" label="Available for Lending" value="TZS {{ number_format($stats['available']) }}" hint2="Deposits − disbursed − withdrawals" />
    </div>

    <!-- Cash Accounts + Operations -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <x-data-card title="Cash Accounts" :count="$accounts->count()">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Name</th>
                            <th>Source</th>
                            <th class="text-right">Balance</th>
                            <th class="text-right">Transactions</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($accounts as $account)
                        <tr>
                            <td class="font-semibold" style="color:#800020;">{{ $account->account_no }}</td>
                            <td class="font-semibold text-gray-900">{{ $account->name }}</td>
                            <td class="text-gray-500">{{ ucfirst($account->source) }}</td>
                            <td class="text-right tabular-nums font-semibold">TZS {{ number_format($account->balance) }}</td>
                            <td class="text-right tabular-nums text-gray-500">{{ number_format($account->transactions_count) }}</td>
                            <td>
                                <span class="badge badge-{{ $account->status === 'Active' ? 'green' : 'red' }}">{{ $account->status }}</span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6">
                                <x-empty icon="fa-wallet" title="No accounts" subtitle="Create one to start funding loans." />
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-data-card>
        </div>

        <x-section icon="fa-exchange-alt" title="Deposit / Withdraw" subtitle="Move funds in and out of the loan fund">
            @if($accounts->where('status', 'Active')->isEmpty())
                <p class="text-sm text-gray-400">No active accounts. Create one first.</p>
            @else
                <form method="POST" action="{{ route('accounting.loan_fund.deposit') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="form-label">Account</label>
                        <x-form.select name="account_id" required>
                            @foreach($accounts->where('status', 'Active') as $account)
                                <option value="{{ $account->id }}">{{ $account->account_no }} - {{ $account->name }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div>
                        <label class="form-label">Amount (TZS) <span class="req">*</span></label>
                        <x-form.input type="number" step="0.01" min="0.01" name="amount" required />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Source</label>
                            <x-form.select name="source">
                                <option value="internal">Internal</option>
                                <option value="share_capital">Share Capital</option>
                                <option value="bank">Bank Loan</option>
                                <option value="donor">Donor</option>
                                <option value="other">Other</option>
                            </x-form.select>
                        </div>
                        <div>
                            <label class="form-label">Reference</label>
                            <x-form.input type="text" name="reference" placeholder="Optional" />
                        </div>
                    </div>
                    <button type="submit" class="kade-btn kade-btn-primary w-full">
                        <i class="fas fa-arrow-down"></i> Deposit to Fund
                    </button>
                </form>
                <form method="POST" action="{{ route('accounting.loan_fund.withdraw') }}" class="space-y-3 pt-3 border-t border-gray-100">
                    @csrf
                    <div>
                        <label class="form-label">Account</label>
                        <x-form.select name="account_id" required>
                            @foreach($accounts->where('status', 'Active') as $account)
                                <option value="{{ $account->id }}">{{ $account->account_no }} - {{ $account->name }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div>
                        <label class="form-label">Amount (TZS) <span class="req">*</span></label>
                        <x-form.input type="number" step="0.01" min="0.01" name="amount" required />
                    </div>
                    <div>
                        <label class="form-label">Description</label>
                        <x-form.input type="text" name="description" placeholder="e.g., Withdraw capital" />
                    </div>
                    <button type="submit" class="kade-btn kade-btn-outline w-full" data-confirm="Confirm withdrawal?">
                        <i class="fas fa-arrow-up"></i> Withdraw from Fund
                    </button>
                </form>
            @endif
        </x-section>
    </div>

    <!-- Recent Transactions -->
    <x-data-card title="Recent Transactions">
        <x-slot:actions>
            <a href="{{ route('accounting.loan_fund.history') }}" class="text-xs font-semibold hover:underline" style="color:#800020;">View All →</a>
        </x-slot:actions>
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recent as $t)
                <tr>
                    <td class="text-gray-500">{{ $t->transaction_date?->format('d M Y') }}</td>
                    <td class="font-semibold" style="color:#800020;">{{ $t->account?->account_no ?? '—' }}</td>
                    <td>
                        <span class="badge badge-{{ $t->type === 'Deposit' ? 'green' : 'red' }}">{{ $t->type }}</span>
                    </td>
                    <td>{{ $t->description }}</td>
                    <td class="text-right tabular-nums font-semibold">TZS {{ number_format($t->amount) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5">
                        <x-empty icon="fa-clock-rotate-left" title="No transactions" subtitle="No transactions yet." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>
</div>

<!-- New Account Modal -->
<x-modal id="accountModal" icon="fa-wallet" title="New Loan Fund Account" subtitle="Create a cash account to hold loan fund capital">
    <form method="POST" action="{{ route('accounting.loan_fund.accounts.store') }}" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Account Name <span class="req">*</span></label>
            <x-form.input type="text" name="name" required placeholder="e.g., Main Cash Box" />
        </div>
        <div>
            <label class="form-label">Source <span class="req">*</span></label>
            <x-form.select name="source" required>
                <option value="internal">Internal</option>
                <option value="share_capital">Share Capital</option>
                <option value="bank">Bank Loan</option>
                <option value="donor">Donor</option>
                <option value="other">Other</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Opening Balance (TZS)</label>
            <x-form.input type="number" step="0.01" min="0" name="opening_balance" value="0" />
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.textarea name="description" rows="2"></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
            <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('accountModal')">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-save"></i> Create Account</button>
        </div>
    </form>
</x-modal>
@endsection