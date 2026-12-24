@extends('layouts.app')

@section('title', 'Chart of Accounts')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="ph-tree-structure" title="Chart of Accounts" subtitle="Accounts, types, normal balances and journal usage">
</x-page-head>

<div class="space-y-6">
    {{-- Filters --}}
    <div class="filter-bar">
        <form method="GET" action="{{ route('accounting.coa') }}" class="flex flex-wrap items-end gap-4">
            <div class="flex-1 min-w-[180px]">
                <label class="form-label">Filter by Type</label>
                <x-form.select name="type">
                    <option value="">All Types</option>
                    @foreach($types as $type)
                        <option value="{{ $type }}" {{ request('type') === $type ? 'selected' : '' }}>{{ ucfirst($type) }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Filter</button>
            @if(request('type'))
                <a href="{{ route('accounting.coa') }}" class="kade-btn kade-btn-outline">Clear</a>
            @endif
        </form>
    </div>

    {{-- Summary Stats --}}
    @if($totals->count())
        @php
            $toneMap = ['asset' => 'blue', 'liability' => 'red', 'equity' => 'purple', 'income' => 'green', 'expense' => 'amber'];
            $iconMap = ['asset' => 'ph-buildings', 'liability' => 'ph-credit-card', 'equity' => 'ph-scales', 'income' => 'ph-trend-up', 'expense' => 'ph-trend-down'];
        @endphp
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            @foreach($totals as $label => $total)
                <x-stat-card :icon="$iconMap[strtolower($label)] ?? 'ph-money-wavy'" tone="{{ $toneMap[strtolower($label)] ?? 'brand' }}" label="{{ $types[$label] ?? $label }}" value="{{ number_format($total) }}" />
            @endforeach
        </div>
    @endif

    {{-- Inline Add Form --}}
    <x-section icon="ph-plus" title="Add New Account" subtitle="Create a new chart of accounts entry">
        <x-slot:actions>
            <button type="button" id="addCoaToggle" class="kade-btn kade-btn-outline kade-btn-sm" title="Toggle form">
                <i class="ph ph-caret-down transition-transform" id="addCoaIcon"></i>
            </button>
        </x-slot:actions>
        <div id="addCoaForm" class="hidden">
            <form method="POST" action="{{ route('accounting.coa.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                @csrf
                <div>
                    <label class="form-label">Code <span class="req">*</span></label>
                    <x-form.input type="text" name="code" value="{{ old('code') }}" required placeholder="e.g. 1001" maxlength="10" />
                </div>
                <div>
                    <label class="form-label">Name <span class="req">*</span></label>
                    <x-form.input type="text" name="name" value="{{ old('name') }}" required placeholder="Account name" />
                </div>
                <div>
                    <label class="form-label">Type <span class="req">*</span></label>
                    <x-form.select name="type" required>
                        <option value="">Select Type</option>
                        @foreach($types as $type)
                            <option value="{{ $type }}" {{ old('type') === $type ? 'selected' : '' }}>{{ ucfirst($type) }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">Normal Balance <span class="req">*</span></label>
                    <x-form.select name="normal_balance" required>
                        <option value="debit" {{ old('normal_balance') === 'debit' ? 'selected' : '' }}>Debit</option>
                        <option value="credit" {{ old('normal_balance') === 'credit' ? 'selected' : '' }}>Credit</option>
                    </x-form.select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="kade-btn kade-btn-gold w-full">Create Account</button>
                </div>
            </form>
        </div>
    </x-section>

    {{-- COA Table --}}
    <x-data-card title="Accounts" :count="$coas->total()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Name</th>
                    <th>Type</th>
                    <th class="text-center">Normal Balance</th>
                    <th class="text-center">Journal Lines</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($coas as $coa)
                    <tr>
                        <td class="font-mono font-semibold" style="color:#2F5D5B;">{{ $coa->code }}</td>
                        <td>{{ $coa->name }}</td>
                        <td>
                            @php
                                $typeBadge = [
                                    'asset' => 'badge-blue',
                                    'liability' => 'badge-red',
                                    'equity' => 'badge-purple',
                                    'income' => 'badge-green',
                                    'expense' => 'badge-amber',
                                ];
                            @endphp
                            <span class="badge {{ $typeBadge[strtolower($coa->type)] ?? 'badge-gray' }}">{{ ucfirst($coa->type) }}</span>
                        </td>
                        <td class="text-center capitalize">{{ $coa->normal_balance }}</td>
                        <td class="text-center">
                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-full text-sm font-medium {{ $coa->journal_lines_count > 0 ? 'bg-gray-100 text-gray-700' : 'bg-gray-50 text-gray-400' }}">
                                {{ $coa->journal_lines_count }}
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <form method="POST" action="{{ route('accounting.coa.destroy', $coa) }}" class="inline" data-confirm="Delete this account?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete">
                                        <i class="ph ph-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-empty icon="ph-tree-structure" title="No accounts found" subtitle="Accounts will appear here once added." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <x-slot:footer>
            <div class="px-6 py-4">{{ $coas->withQueryString()->links() }}</div>
        </x-slot:footer>
    </x-data-card>
</div>

@push('scripts')
<script>
    document.getElementById('addCoaToggle').addEventListener('click', function() {
        const form = document.getElementById('addCoaForm');
        const icon = document.getElementById('addCoaIcon');
        form.classList.toggle('hidden');
        icon.classList.toggle('rotate-180');
    });
</script>
@endpush
@endsection