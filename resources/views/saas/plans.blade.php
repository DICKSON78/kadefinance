@extends('layouts.app')

@section('title', 'Plans & Pricing')

@section('content')
<div class="space-y-6">
    @php
        $featureLabels = \App\Models\Plan::featureLabels();
        $limitLabels = \App\Models\Plan::LIMITS;
        $f = $editPlan?->features() ?? array_fill_keys(array_keys($limitLabels), 0);
    @endphp

    <x-page-head icon="ph-tag" icon-tone="gold" title="Plans & Pricing" subtitle="SaaS plan catalogue and per-institution custom pricing">
        <x-slot:actions>
            <button type="button" class="kade-btn kade-btn-primary" onclick="document.getElementById('planFormCard').classList.toggle('hidden'); document.getElementById('planFormCard').scrollIntoView({behavior:'smooth'})">
                <i class="ph ph-plus"></i> {{ $editPlan ? 'Edit' : 'New' }} Plan
            </button>
        </x-slot:actions>
    </x-page-head>

    <div id="planFormCard" class="card {{ $errors->any() || $editPlan ? '' : 'hidden' }}">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">{{ $editPlan ? 'Edit Plan — ' . $editPlan->name : 'New Plan' }}</h3>
            <span class="text-xs text-gray-400">Global catalog (no institution) or custom plan for one tenant</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ $editPlan ? route('saas.plans.update', $editPlan) : route('saas.plans.store') }}">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="kade-label">Plan Name *</label>
                        <x-form.input type="text" name="name" value="{{ old('name', $editPlan?->name) }}" placeholder="e.g. Growth" required />
                    </div>
                    <div>
                        <label class="kade-label">Code</label>
                        <x-form.input type="text" name="code" value="{{ old('code', $editPlan?->code) }}" placeholder="e.g. GROWTH" />
                    </div>
                    <div>
                        <label class="kade-label">Tenant</label>
                        <x-form.select name="institution_id">
                            <option value="">— Global catalogue plan —</option>
                            @foreach ($institutions as $institution)
                                <option value="{{ $institution->id }}" {{ (string) old('institution_id', $editPlan?->institution_id) === (string) $institution->id ? 'selected' : '' }}>{{ $institution->name }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div>
                        <label class="kade-label">Monthly Price (TZS) *</label>
                        <x-form.input type="number" step="0.01" min="0" name="monthly_price" value="{{ old('monthly_price', $editPlan?->monthly_price) }}" placeholder="0.00" required />
                    </div>
                    <div>
                        <label class="kade-label">Annual Discount (%)</label>
                        <x-form.input type="number" step="0.01" min="0" max="100" name="annual_discount_pct" value="{{ old('annual_discount_pct', $editPlan?->annual_discount_pct) }}" placeholder="0" />
                    </div>
                    <div class="flex items-end pb-1">
                        <label class="kade-label flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 rounded border-gray-300 text-[#5F6299] focus:ring-[#6E72A8]" {{ old('is_active', $editPlan?->is_active ?? true) ? 'checked' : '' }}>
                            Active plan
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                    @foreach ($limitLabels as $key => $label)
                        <div>
                            <label class="kade-label">{{ $label }} (0 = unlimited)</label>
                            <x-form.input type="number" min="0" name="limit_{{ $key }}" value="{{ old('limit_' . $key, $f[$key] ?? 0) }}" />
                        </div>
                    @endforeach
                </div>

                <p class="kade-label mt-4">Feature toggles</p>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-2 mt-2">
                    @foreach ($featureLabels as $key => $label)
                        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="checkbox" name="feature_{{ $key }}" value="1" class="h-4 w-4 rounded border-gray-300 text-[#5F6299] focus:ring-[#6E72A8]" {{ old('feature_' . $key, $editPlan ? (bool) ($f[$key] ?? false) : true) ? 'checked' : '' }}>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>

                <div class="mt-5 flex gap-3">
                    <button type="submit" class="kade-btn kade-btn-primary">{{ $editPlan ? 'Save Changes' : 'Create Plan' }}</button>
                    @if($editPlan)
                        <a href="{{ route('saas.plans') }}" class="kade-btn kade-btn-outline">Cancel</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Plan catalogue</h3>
            <form method="GET" action="{{ route('saas.plans') }}" class="flex items-center gap-2">
                <x-form.input type="text" name="q" value="{{ request('q') }}" placeholder="Search plan..." style="width:200px;" />
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-magnifying-glass"></i></button>
            </form>
        </div>
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>Type</th>
                        <th class="text-right">Price/mo</th>
                        <th class="text-right">Annual disc.</th>
                        <th>Features</th>
                        <th class="text-right">Subs</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        @php
                            $pf = $plan->features();
                            $enabled = collect($featureLabels)->filter(fn ($label, $key) => (bool) ($pf[$key] ?? false))->values();
                        @endphp
                        <tr>
                            <td>
                                <p class="font-medium text-gray-900">{{ $plan->name }}</p>
                                <p class="text-xs text-gray-500">{{ $plan->code ?: '—' }}</p>
                            </td>
                            <td>
                                @if($plan->institution_id)
                                    <span class="badge badge-brand">Custom</span>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $plan->institution?->name }}</p>
                                @else
                                    <span class="badge badge-blue">Catalog</span>
                                @endif
                            </td>
                            <td class="text-right font-medium">TZS {{ number_format((float) $plan->monthly_price) }}</td>
                            <td class="text-right">{{ rtrim(rtrim(number_format((float) $plan->annual_discount_pct, 2), '0'), '.') }}%</td>
                            <td>
                                <div class="flex flex-wrap gap-1 max-w-xs">
                                    @forelse ($enabled->take(5) as $label)
                                        <span class="badge badge-gray">{{ $label }}</span>
                                    @empty
                                        <span class="badge badge-gray">No features</span>
                                    @endforelse
                                    @if($enabled->count() > 5)
                                        <span class="badge badge-gray">+{{ $enabled->count() - 5 }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-right">{{ number_format($plan->subscriptions_count) }}</td>
                            <td>
                                @if($plan->is_active)
                                    <span class="badge badge-green">Active</span>
                                @else
                                    <span class="badge badge-red">Inactive</span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('saas.plans.toggle', $plan) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="kade-btn kade-btn-outline">{{ $plan->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    </form>
                                    <a href="{{ route('saas.plans', ['edit' => $plan->id]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>
                                    <x-record-actions kind="plan" :record="$plan" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-gray-500 py-8">No plans found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection