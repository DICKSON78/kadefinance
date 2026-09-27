@extends('layouts.app')

@section('title', $group->name . ' - KADEFinance')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

@php
    $cf = $group->config;
    $balances = collect();
    foreach ($group->meetings as $m) {
        foreach ($m->items as $it) {
            $b = $balances->get($it->member_id, ['disb' => 0, 'repay' => 0]);
            $b['disb'] += (float) $it->loan_disbursed;
            $b['repay'] += (float) $it->loan_repayment;
            $balances->put($it->member_id, $b);
        }
    }
@endphp
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-people-roof"></i>
        </div>
        <div>
            <h1>{{ $group->name }}</h1>
            <p class="subtitle">{{ $group->code }} — VICOBA · meets {{ $cf['meeting_day'] }} · Shares TZS {{ number_format($cf['share_value']) }} · Cycle {{ $cf['cycle_months'] }} months · Loan term {{ $cf['cycle_weeks'] }} wks
                · <span class="{{ $group->cycle_status === 'Active' ? 'text-green-600' : 'text-amber-600' }}">{{ $group->cycle_status }}</span> #{{ $group->cycle_number }}</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <a href="{{ route('vicoba.meeting.create', $group->id) }}" class="kade-btn kade-btn-primary"><i class="fas fa-calendar-week"></i> Open Meeting</a>
        <a href="{{ route('vicoba.fund', $group->id) }}" class="kade-btn kade-btn-outline"><i class="fas fa-scale-balanced"></i> Fund Ledger</a>
        <a href="{{ route('vicoba.reports', $group->id) }}" class="kade-btn kade-btn-outline"><i class="fas fa-chart-bar"></i> Reports</a>
        <a href="{{ route('vicoba.edit', $group->id) }}" class="kade-btn kade-btn-outline"><i class="fas fa-gear"></i> Settings</a>
        @if ($group->cycle_status === 'Active')
        <a href="{{ route('vicoba.shareout', $group->id) }}" class="kade-btn kade-btn-outline"><i class="fas fa-hand-holding-heart"></i> Cycle Close / Share-Out</a>
        @else
        <form method="POST" action="{{ route('vicoba.cycle.start', $group->id) }}">
            @csrf
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-play"></i> Start Cycle {{ $group->cycle_number + 1 }}</button>
        </form>
        @endif
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</button>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-users" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Members</p>
            <p class="stat-value">{{ $group->members->count() }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(22,163,74,0.1);"><i class="fas fa-piggy-bank" style="color:#16a34a;"></i></div>
        <div>
            <p class="stat-label">Loan Fund</p>
            <p class="stat-value">TZS {{ number_format($group->loan_fund) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-shield-heart" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">Social Fund</p>
            <p class="stat-value">TZS {{ number_format($group->social_fund) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(59,130,246,0.1);"><i class="fas fa-coins" style="color:#3b82f6;"></i></div>
        <div>
            <p class="stat-label">Member Shares</p>
            <p class="stat-value">TZS {{ number_format($group->membersShareCapital) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(220,38,38,0.1);"><i class="fas fa-file-invoice" style="color:#dc2626;"></i></div>
        <div>
            <p class="stat-label">Internal Loans Out</p>
            <p class="stat-value" style="color:#dc2626;">TZS {{ number_format($group->outstandingInternalLoans) }}</p>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    {{-- Members --}}
    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Members</h3>
            <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('vicoba.member.store', $group->id) }}" class="flex items-center gap-2">
                    @csrf
                    <x-form.select name="client_id" required onchange="this.form.roleSelect ? null : null">
                        <option value="">Add client…</option>
                        @foreach ($availableClients as $c)
                            <option value="{{ $c->id }}">{{ $c->full_name }} ({{ $c->client_no }})</option>
                        @endforeach
                    </x-form.select>
                    <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-user-plus"></i> Add</button>
                </form>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Member No</th>
                        <th>Name</th>
                        <th class="text-right">Shares (TZS)</th>
                        <th class="text-right">Social (TZS)</th>
                        <th class="text-right">Loan Out (TZS)</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($group->members as $m)
                    @php
                        $mb = $m->pivot;
                        $bal = $balances->get($mb->id, ['disb' => 0, 'repay' => 0]);
                        $loanOut = max(0, $bal['disb'] - $bal['repay']);
                    @endphp
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $mb->member_no }}</td>
                        <td class="font-medium">
                            <a href="{{ route('vicoba.passbook', $mb->id) }}" class="hover:underline">{{ $m->full_name }}</a>
                            <span class="block text-xs text-gray-400">{{ $m->phone }}</span>
                        </td>
                        <td class="text-right">TZS {{ number_format($mb->share_capital, 2) }}</td>
                        <td class="text-right">TZS {{ number_format($mb->social_fund, 2) }}</td>
                        <td class="text-right {{ $loanOut > 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">TZS {{ number_format($loanOut, 2) }}</td>
                        <td>
                            <form method="POST" action="{{ route('vicoba.member.update', [$group->id, $mb->id]) }}" class="flex items-center gap-1">
                                @csrf @method('PATCH')
                                <x-form.select name="role" class="!py-0.5 !text-xs" onchange="this.form.submit()">
                                    @foreach (['Member', 'Chairperson', 'Secretary', 'Treasurer', 'Loan Officer'] as $r)
                                        <option value="{{ $r }}" {{ $mb->role === $r ? 'selected' : '' }}>{{ $r }}</option>
                                    @endforeach
                                </x-form.select>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('vicoba.member.update', [$group->id, $mb->id]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $mb->is_active ? '0' : '1' }}">
                                <button type="submit" class="text-xs px-2 py-1 rounded-full {{ $mb->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $mb->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </form>
                        </td>
                        <td class="text-right">
                            <div class="flex justify-end gap-2 text-xs">
                                <a href="{{ route('vicoba.passbook', $mb->id) }}" class="text-blue-600 hover:underline"><i class="fas fa-book"></i> Passbook</a>
                                <a href="{{ route('vicoba.certificate', $mb->id) }}" class="text-gray-600 hover:underline" target="_blank"><i class="fas fa-award"></i> Cert</a>
                                @if ($mb->share_capital == 0 && $loanOut == 0)
                                <form method="POST" action="{{ route('vicoba.member.destroy', [$group->id, $mb->id]) }}" data-confirm="Remove this member?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:underline"><i class="fas fa-user-minus"></i></button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-8 text-gray-400">No members yet. Add clients from the form above.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Meetings sidebar --}}
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Meetings</h3>
            <a href="{{ route('vicoba.meeting.create', $group->id) }}" class="kade-btn kade-btn-primary !px-3 !py-1 text-xs"><i class="fas fa-plus"></i></a>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Date</th>
                        <th class="text-right">Cash TZS</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($group->meetings->sortByDesc('meeting_date') as $m)
                    <tr>
                        <td class="font-semibold">{{ $m->meeting_no }}</td>
                        <td>{{ $m->meeting_date->format('d/m/Y') }}</td>
                        <td class="text-right font-medium">+{{ number_format($m->cash_in - $m->cash_out) }}</td>
                        <td>
                            @if ($m->status === 'Open')
                            <form method="POST" action="{{ route('vicoba.meeting.close', $m->id) }}">
                                @csrf
                                <button type="submit" class="text-xs text-amber-600 hover:underline"><i class="fas fa-lock-open"></i> {{ $m->items->count() }} items · Close</button>
                            </form>
                            @else
                            <span class="text-xs px-2 py-1 rounded-full bg-green-100 text-green-700">Closed</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center py-8 text-gray-400">No meetings yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-body border-t border-gray-200 mt-2">
            <h4 class="text-sm font-semibold text-gray-700 mb-2">Institution Loans to Group</h4>
            @forelse ($group->loans as $loan)
            <p class="text-xs text-gray-600 py-1 border-b">
                <span class="font-semibold">{{ $loan->loan_no }}</span> · TZS {{ number_format($loan->outstandingBalance) }}
                · <span class="{{ $loan->isOverdue() ? 'text-red-600' : 'text-green-600' }}">{{ $loan->status }}</span>
            </p>
            @empty
            <p class="text-xs text-gray-400">No institution loans to this group.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection