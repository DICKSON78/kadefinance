@extends('layouts.app')

@section('title', 'VICOBA Groups - KADEFinance')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $groups->first()])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-people-roof"></i>
        </div>
        <div>
            <h1>VICOBA Mkuu</h1>
            <p class="subtitle">Village Community Banks — weekly meetings, share capital, social fund &amp; internal loans</p>
        </div>
    </div>
    <div class="page-header-right">
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('vicobaModal')">
            <i class="fas fa-plus"></i>
            <span>Start a New VICOBA</span>
        </button>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-people-roof" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">VICOBA Groups</p>
            <p class="stat-value">{{ $groups->count() }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(59,130,246,0.1);"><i class="fas fa-users" style="color:#3b82f6;"></i></div>
        <div>
            <p class="stat-label">Total Members</p>
            <p class="stat-value">{{ $totalMembers }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(22,163,74,0.1);"><i class="fas fa-piggy-bank" style="color:#16a34a;"></i></div>
        <div>
            <p class="stat-label">Loan Fund</p>
            <p class="stat-value">TZS {{ number_format($totalLoanFund) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-shield-heart" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">Social Fund</p>
            <p class="stat-value">TZS {{ number_format($totalSocialFund) }}</p>
        </div>
    </div>
</div>

<div class="space-y-8">
    {{-- Existing groups --}}
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold text-gray-900">VICOBA Groups</h2>
            <span class="text-xs text-gray-500">{{ $groups->count() }} group{{ $groups->count() === 1 ? '' : 's' }}</span>
        </div>
        @forelse ($groups as $g)
        <a href="{{ route('vicoba.show', $g->id) }}" class="card p-5 block hoverable-card">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="stat-icon" style="background:rgba(128,0,32,0.1);">
                        <i class="fas fa-people-roof" style="color:#800020;"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">{{ $g->name }}</h3>
                        <p class="text-xs text-gray-500">{{ $g->code }} · {{ $g->members->count() }} members · meets {{ $g->config['meeting_day'] }}</p>
                    </div>
                </div>
                <div class="text-right text-xs">
                    <span class="inline-block px-2 py-1 rounded-full {{ $g->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                        {{ $g->is_active ? 'Active' : 'Closed' }}
                    </span>
                </div>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 text-center">
                <div class="rounded-lg p-3" style="background:#f8fafc;">
                    <p class="text-xs text-gray-500">Loan Fund</p>
                    <p class="text-sm font-bold text-gray-900">TZS {{ number_format($g->loan_fund) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:#f8fafc;">
                    <p class="text-xs text-gray-500">Social Fund</p>
                    <p class="text-sm font-bold text-gray-900">TZS {{ number_format($g->social_fund) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:#f8fafc;">
                    <p class="text-xs text-gray-500">Member Shares</p>
                    <p class="text-sm font-bold text-gray-900">TZS {{ number_format($g->membersShareCapital) }}</p>
                </div>
                <div class="rounded-lg p-3" style="background:#f8fafc;">
                    <p class="text-xs text-gray-500">Active Members</p>
                    <p class="text-sm font-bold text-gray-900">{{ $g->members->filter(fn ($m) => (bool) $m->pivot->is_active)->count() }}</p>
                </div>
            </div>
        </a>
        @empty
        <div class="card p-10 text-center text-gray-400">
            <i class="fas fa-people-roof text-3xl mb-3"></i>
            <p>No VICOBA groups yet. Create your first group to begin weekly meetings and member onboarding.</p>
        </div>
        @endforelse
    </div>

    {{-- Charts (replaces the old inline create form) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-semibold text-gray-900">Group Funds</h3>
                <span class="text-xs text-gray-400">Loan fund, social fund &amp; member shares per group</span>
            </div>
            <div class="card-body">
                <canvas id="groupFundsChart" style="height:260px;"></canvas>
            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-semibold text-gray-900">Fund Flow</h3>
                <span class="text-xs text-gray-400">Cash in vs out over the last 6 months</span>
            </div>
            <div class="card-body">
                <canvas id="fundFlowChart" style="height:260px;"></canvas>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const groupFunds = @json($groupFunds);
    new Chart(document.getElementById('groupFundsChart'), {
        type: 'bar',
        data: {
            labels: groupFunds.labels,
            datasets: [
                { label: 'Loan Fund', data: groupFunds.loan, backgroundColor: 'rgba(128,0,32,0.75)', borderColor: '#800020', borderWidth: 1, borderRadius: 5 },
                { label: 'Social Fund', data: groupFunds.social, backgroundColor: 'rgba(232,180,76,0.7)', borderColor: '#e8b44c', borderWidth: 1, borderRadius: 5 },
                { label: 'Member Shares', data: groupFunds.shares, backgroundColor: 'rgba(59,130,246,0.5)', borderColor: '#3b82f6', borderWidth: 1, borderRadius: 5 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: { callbacks: { label: ctx => ctx.dataset.label + ': TZS ' + ctx.parsed.y.toLocaleString() } }
            },
            scales: { y: { beginAtZero: true, ticks: { callback: v => 'TZS ' + v.toLocaleString() } } }
        }
    });

    const fundFlow = @json($fundFlow);
    new Chart(document.getElementById('fundFlowChart'), {
        type: 'bar',
        data: {
            labels: fundFlow.months,
            datasets: [
                { label: 'Cash In', data: fundFlow.in, backgroundColor: 'rgba(22,163,74,0.7)', borderColor: '#16a34a', borderWidth: 1, borderRadius: 5 },
                { label: 'Cash Out', data: fundFlow.out, backgroundColor: 'rgba(239,68,68,0.6)', borderColor: '#ef4444', borderWidth: 1, borderRadius: 5 },
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: { callbacks: { label: ctx => ctx.dataset.label + ': TZS ' + ctx.parsed.y.toLocaleString() } }
            },
            scales: { y: { beginAtZero: true, ticks: { callback: v => 'TZS ' + v.toLocaleString() } } }
        }
    });
</script>
@endpush

<x-modal id="vicobaModal" icon="fa-people-roof" title="Start a New VICOBA" subtitle="SACCOS / community bank setup" size="xl">
    <form method="POST" action="{{ route('vicoba.store') }}" class="space-y-4">
        @csrf
        <div>
            <label class="kade-label">Group Name</label>
            <x-form.input type="text" name="name" placeholder="e.g. Umoja VICOBA" required />
        </div>
        <div>
            <label class="kade-label">Description</label>
            <x-form.textarea name="description" rows="2" placeholder="Optional notes"></x-form.textarea>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="kade-label">Branch</label>
                <x-form.select name="branch_id">
                    <option value="">—</option>
                    @foreach (\App\Models\Branch::orderBy('name')->get() as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Center</label>
                <x-form.select name="center_id">
                    <option value="">—</option>
                    @foreach (\App\Models\Center::orderBy('name')->get() as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div>
                <label class="kade-label">Share Value (TZS)</label>
                <x-form.input type="number" name="share_value" value="2000" min="100" required />
            </div>
            <div>
                <label class="kade-label">Social Fund (TZS/week)</label>
                <x-form.input type="number" name="social_fund_amount" value="1000" min="0" required />
            </div>
            <div>
                <label class="kade-label">Fine (TZS)</label>
                <x-form.input type="number" name="fine_amount" value="500" min="0" />
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div>
                <label class="kade-label">Max Loan = Shares ×</label>
                <x-form.input type="number" name="max_loan_multiple" value="3" min="1" step="0.5" />
            </div>
            <div>
                <label class="kade-label">Cycle Length (months)</label>
                <x-form.input type="number" name="cycle_months" value="12" min="1" />
            </div>
            <div>
                <label class="kade-label">Loan Term (weeks)</label>
                <x-form.input type="number" name="cycle_weeks" value="52" min="1" />
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="kade-label">Meeting Day</label>
                <x-form.select name="meeting_day">
                    @foreach (['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $d)
                        <option value="{{ $d }}" {{ $d === 'Saturday' ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </div>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-plus"></i> Create VICOBA Group</button>
    </form>
</x-modal>
@endsection