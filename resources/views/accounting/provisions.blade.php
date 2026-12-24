@extends('layouts.app')

@section('title', 'Loan Loss Provisions - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="ph-shield-check" title="Loan Loss Provisions" subtitle="Provisioning rules, calculation and posting">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('ruleModal')">
            <i class="ph ph-plus"></i>
            <span>Add Rule</span>
        </button>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    <!-- Calculate & Post -->
    <x-section icon="ph-calculator" title="Run Provisioning" subtitle="Refresh history, preview the calculation, or post provisions">
        <form method="GET" action="{{ route('accounting.provisions') }}" class="flex flex-wrap items-end gap-4 mb-4">
            <div class="w-56">
                <label class="form-label">As of Date</label>
                <x-form.input type="date" name="date" value="{{ request('date', today()->toDateString()) }}" />
            </div>
            <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-clockwise"></i> Refresh History</button>
        </form>
        <form method="POST" action="{{ route('accounting.provisions.calculate') }}" class="flex flex-wrap items-end gap-4" id="calcForm">
            @csrf
            <div class="w-56">
                <label class="form-label">As of Date</label>
                <x-form.input type="date" name="as_of_date" value="{{ today()->toDateString() }}" id="calc_date" />
            </div>
            <button type="submit" class="kade-btn kade-btn-gold">
                <i class="ph ph-arrows-clockwise"></i> Calculate Preview
            </button>
        </form>
        <form method="POST" action="{{ route('accounting.provisions.post') }}" class="flex flex-wrap items-end gap-4 mt-3">
            @csrf
            <div class="w-56">
                <label class="form-label">As of Date</label>
                <x-form.input type="date" name="as_of_date" value="{{ today()->toDateString() }}" />
            </div>
            <button type="submit" class="kade-btn kade-btn-primary" data-confirm="Post provisions? This creates journal entries and reverses any existing provisions for the date.">
                <i class="ph ph-check-circle"></i> Post Provisions
            </button>
        </form>
    </x-section>

    <!-- Preview -->
    @if($preview && $preview['status'])
        <x-data-card title="Provision Preview" :subtitle="\Carbon\Carbon::parse($preview['as_of_date'] ?? now())->format('d M Y') . ' · Total: TZS ' . number_format($preview['total_provision']) . ' (' . $preview['loan_count'] . ' loans)'">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Loan ID</th>
                        <th class="text-right">Outstanding Principal</th>
                        <th class="text-right">Provision %</th>
                        <th class="text-right">Provision Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($preview['provisions'] as $prov)
                    <tr>
                        <td class="font-semibold" style="color:#2F5D5B;">Loan #{{ $prov['loan_id'] }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($prov['outstanding_principal']) }}</td>
                        <td class="text-right tabular-nums">{{ \App\Models\ProvisioningRule::find($prov['provisioning_rule_id'])?->provision_percentage ?? '—' }}%</td>
                        <td class="text-right tabular-nums font-semibold">TZS {{ number_format($prov['provision_amount']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </x-data-card>
    @endif

    <!-- Rules -->
    <x-data-card title="Provisioning Rules" :count="$rules->count()" :subtitle="$activeRules->count().' active rule(s)'">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>PAR Days</th>
                    <th class="text-right">Provision %</th>
                    <th>Description</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rules as $rule)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $rule->name }}</td>
                    <td>
                        {{ $rule->min_par_days }} - {{ $rule->max_par_days ?? '∞' }} days
                    </td>
                    <td class="text-right tabular-nums font-semibold" style="color:#2F5D5B;">{{ number_format($rule->provision_percentage, 2) }}%</td>
                    <td class="text-gray-500">{{ $rule->description }}</td>
                    <td>
                        <span class="badge badge-{{ $rule->is_active ? 'green' : 'gray' }}">{{ $rule->is_active ? 'Active' : 'Inactive' }}</span>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5">
                        <x-empty icon="ph-shield-check" title="No provisioning rules" subtitle="No provisioning rules defined. Add rules to enable provisioning." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>

    <!-- History -->
    <x-data-card title="Provision History">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Loan</th>
                    <th>Rule</th>
                    <th class="text-right">Outstanding</th>
                    <th class="text-right">Provision Amount</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($history as $prov)
                <tr>
                    <td class="text-gray-500">{{ $prov->provision_date?->format('d M Y') }}</td>
                    <td class="font-semibold" style="color:#2F5D5B;">Loan #{{ $prov->loan_id }}</td>
                    <td>{{ $prov->rule?->name ?? '—' }}</td>
                    <td class="text-right tabular-nums">TZS {{ number_format($prov->outstanding_principal) }}</td>
                    <td class="text-right tabular-nums font-semibold">TZS {{ number_format($prov->provision_amount) }}</td>
                    <td>
                        <span class="badge badge-{{ $prov->status === 'Active' ? 'green' : 'gray' }}">{{ $prov->status }}</span>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6">
                        <x-empty icon="ph-clock-counter-clockwise" title="No provisions posted" subtitle="No provisions posted yet." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>
            <div class="px-6 py-4">
                {{ $history->links() }}
            </div>
        </x-slot:footer>
    </x-data-card>
</div>

<!-- Add/Edit Rule Modal -->
<x-modal id="ruleModal" icon="ph-sliders-horizontal" title="New Provisioning Rule" subtitle="Define a provisioning rule for delinquent loans">
    <form method="POST" action="{{ route('accounting.provisions.rules_store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="id" value="">
        <div>
            <label class="form-label">Rule Name <span class="req">*</span></label>
            <x-form.input type="text" name="name" required placeholder="e.g., Substandard" />
        </div>
        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="form-label">Min PAR Days <span class="req">*</span></label>
                <x-form.input type="number" name="min_par_days" min="0" value="0" required />
            </div>
            <div>
                <label class="form-label">Max PAR Days</label>
                <x-form.input type="number" name="max_par_days" min="1" placeholder="∞" />
            </div>
            <div>
                <label class="form-label">Provision % <span class="req">*</span></label>
                <x-form.input type="number" name="provision_percentage" step="0.01" min="0" max="100" required />
            </div>
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.textarea name="description" rows="2"></x-form.textarea>
        </div>
        <div>
            <label class="form-label">Active?</label>
            <x-form.select name="is_active">
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </x-form.select>
        </div>
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
            <button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('ruleModal')">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Rule</button>
        </div>
    </form>
</x-modal>
@endsection