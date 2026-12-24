@extends('layouts.app')

@section('title', 'Settings · ' . $group->name . ' - KADEFinance')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

@php $cf = $group->config; @endphp
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-gear-six"></i>
        </div>
        <div>
            <h1>Group Settings</h1>
            <p class="subtitle">{{ $group->code }} — {{ $group->name }}</p>
        </div>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('vicoba.show', $group->id) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back to Group</a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">General</h3>
        </div>
        <form method="POST" action="{{ route('vicoba.update', $group->id) }}" class="card-body space-y-4">
            @csrf @method('PUT')
            <div>
                <label class="kade-label">Group Name</label>
                <x-form.input type="text" name="name" value="{{ old('name', $group->name) }}" required />
                @error('name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="kade-label">Description</label>
                <x-form.textarea name="description" rows="3">{{ old('description', $group->description) }}</x-form.textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Branch</label>
                    <x-form.select name="branch_id">
                        <option value="">—</option>
                        @foreach (\App\Models\Branch::orderBy('name')->get() as $b)
                            <option value="{{ $b->id }}" {{ (int) old('branch_id', $group->branch_id) === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="kade-label">Center</label>
                    <x-form.select name="center_id">
                        <option value="">—</option>
                        @foreach (\App\Models\Center::orderBy('name')->get() as $c)
                            <option value="{{ $c->id }}" {{ (int) old('center_id', $group->center_id) === (int) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Settings</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">VICOBA Rules</h3>
            <span class="text-xs text-gray-400">Used by meetings, loans &amp; reports</span>
        </div>
        <form method="POST" action="{{ route('vicoba.update', $group->id) }}" class="card-body space-y-4">
            @csrf @method('PUT')
            <input type="hidden" name="name" value="{{ $group->name }}">
            <textarea name="description" class="hidden">{{ $group->description }}</textarea>
            <input type="hidden" name="branch_id" value="{{ $group->branch_id }}">
            <input type="hidden" name="center_id" value="{{ $group->center_id }}">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Share Value (TZS)</label>
                    <x-form.input type="number" name="share_value" value="{{ old('share_value', $cf['share_value']) }}" min="100" required />
                </div>
                <div>
                    <label class="kade-label">Social Fund (TZS/week)</label>
                    <x-form.input type="number" name="social_fund_amount" value="{{ old('social_fund_amount', $cf['social_fund_amount']) }}" min="0" required />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Fine (TZS / absent)</label>
                    <x-form.input type="number" name="fine_amount" value="{{ old('fine_amount', $cf['fine_amount']) }}" min="0" />
                </div>
                <div>
                    <label class="kade-label">Max Loan = Shares ×</label>
                    <x-form.input type="number" name="max_loan_multiple" value="{{ old('max_loan_multiple', $cf['max_loan_multiple']) }}" min="1" step="0.5" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Interest Rate (% / loan)</label>
                    <x-form.input type="number" name="interest_rate" value="{{ old('interest_rate', $cf['interest_rate']) }}" min="0" step="0.5" />
                </div>
                <div>
                    <label class="kade-label">Loan Term (weeks)</label>
                    <x-form.input type="number" name="cycle_weeks" value="{{ old('cycle_weeks', $cf['cycle_weeks']) }}" min="1" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Cycle Length (months)</label>
                    <x-form.input type="number" name="cycle_months" value="{{ old('cycle_months', $cf['cycle_months']) }}" min="1" />
                </div>
                <div>
                    <label class="kade-label">Meeting Day</label>
                    <x-form.select name="meeting_day">
                        @foreach (['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $d)
                            <option value="{{ $d }}" {{ old('meeting_day', $cf['meeting_day']) === $d ? 'selected' : '' }}>{{ $d }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Rules</button>
        </form>
    </div>
</div>
@endsection