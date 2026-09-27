@extends('layouts.app')

@section('title', 'Consumer Complaints - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-headset"></i>
        </div>
        <div>
            <h1>Consumer Complaints Register</h1>
            <p class="subtitle">BOT Financial Consumer Protection Regulation (2021) — SLA tracking register</p>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Register a Complaint</h3>
            <span class="text-xs text-gray-400">Respond within 14 working days</span>
        </div>
        <form method="POST" action="{{ route('compliance.complaint_store') }}" class="card-body space-y-4">
            @csrf
            <div>
                <label class="kade-label">Client (if any)</label>
                <x-form.select name="client_id">
                    <option value="">— Non-client / Unknown —</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c->id }}">{{ $c->full_name }} ({{ $c->client_no }})</option>
                    @endforeach
                </x-form.select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Complainant Name</label>
                    <x-form.input type="text" name="complainant_name" required />
                </div>
                <div>
                    <label class="kade-label">Received Date</label>
                    <x-form.input type="date" name="received_at" value="{{ today()->toDateString() }}" required />
                </div>
            </div>
            <div>
                <label class="kade-label">Contact</label>
                <x-form.input type="text" name="contact" placeholder="Phone / email" />
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Channel</label>
                    <x-form.select name="channel">
                        @foreach (['Walk-in', 'Phone', 'Email', 'Letter'] as $ch)
                            <option value="{{ $ch }}">{{ $ch }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="kade-label">Category</label>
                    <x-form.select name="category">
                        @foreach (['Loan', 'Savings', 'Charges', 'Staff', 'Other'] as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>
            <div>
                <label class="kade-label">Priority</label>
                <x-form.select name="priority">
                    @foreach (['Low', 'Normal', 'High'] as $pr)
                        <option value="{{ $pr }}">{{ $pr }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Complaint Details</label>
                <x-form.textarea name="description" rows="3" required></x-form.textarea>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="fas fa-pen-to-square"></i> Register Complaint</button>
        </form>
    </div>

    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Complaint Register</h3>
            <a href="{{ route('compliance.complaints', ['view' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="fas fa-file-csv"></i> CSV</a>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Received</th>
                        <th>Complainant</th>
                        <th>Category</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Description</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($complaints as $c)
                    <tr>
                        <td>{{ $c->received_at->format('d/m/Y') }}</td>
                        <td class="font-medium">{{ $c->complainant_name }}</td>
                        <td>{{ $c->category ?? '—' }}</td>
                        <td>
                            <span class="text-xs px-2 py-1 rounded-full {{ $c->priority === 'High' ? 'bg-red-100 text-red-700' : ($c->priority === 'Normal' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-600') }}">
                                {{ $c->priority }}
                            </span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('compliance.complaint_resolve', $c->id) }}" class="flex items-center gap-1" id="cf-{{ $c->id }}">
                                @csrf
                                <x-form.select name="status" class="!py-1 !px-2 text-xs" onchange="this.form.submit()">
                                    @foreach (['Open', 'In_Progress', 'Resolved', 'Closed'] as $st)
                                        <option value="{{ $st }}" {{ $c->status === $st ? 'selected' : '' }}>{{ str_replace('_', ' ', $st) }}</option>
                                    @endforeach
                                </x-form.select>
                            </form>
                        </td>
                        <td class="text-xs text-gray-600 max-w-xs">{{ $c->description }}</td>
                        <td>
                            @if ($c->status === 'Resolved' && $c->resolved_at)
                                <span class="text-xs text-gray-400">{{ $c->resolved_at->format('d/m/Y') }} by {{ $c->resolver?->name ?? '—' }}</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center py-8 text-gray-400">No complaints registered.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection