@extends('layouts.app')

@section('title', 'Credit Assessment - FedhaDesk')

@php
    $pct = $result ? $result['score'] : 0;
@endphp

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-gauge"></i>
        </div>
        <div>
            <h1>Credit Assessment</h1>
            <p class="subtitle">A score you can explain, for deciding a loan application</p>
        </div>
    </div>
    <div class="flex gap-3">
        <a href="{{ route('credit.monitor') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-bell"></i> Watchlist ({{ $atRisk }})
        </a>
        <button onclick="window.print()" class="kade-btn kade-btn-outline">
            <i class="ph ph-printer"></i> Print
        </button>
    </div>
</div>

@if(session('success'))
    <div class="mb-6 rounded-xl px-4 py-3" style="background:#f0fdf4; border:1px solid #bbf7d0;">
        <p class="text-sm" style="color:#15803d;">{{ session('success') }}</p>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Client selector -->
    <div class="lg:col-span-1 space-y-6">
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: #F4F5FB;">
                        <i class="ph ph-user-check text-sm" style="color:#4E5186;"></i>
                    </div>
                    Select Client
                </h3>
            </div>
            <div class="card-body">
                <form data-manual method="GET" action="{{ route('credit.index') }}" autocomplete="off">
                    @csrf
                    <label class="form-label">Client</label>
                    <x-form.select name="client_id" required>
                        <option value="">Choose client...</option>
                        @foreach($clients as $client)
                            <option value="{{ $client['id'] }}" @selected($selected && $selected->id === $client['id'])>
                                {{ $client['name'] }} — {{ $client['client_no'] }}
                            </option>
                        @endforeach
                    </x-form.select>
                    <button type="submit" class="kade-btn kade-btn-primary kade-btn-block mt-4">
                        <i class="ph ph-chart-line-up"></i> Run Assessment
                    </button>
                </form>

                @if($selected && $result)
                    <form method="POST" action="{{ route('credit.save') }}" class="mt-3">
                        @csrf
                        <input type="hidden" name="client_id" value="{{ $selected->id }}">
                        <button type="submit" class="kade-btn kade-btn-outline kade-btn-block">
                            <i class="ph ph-floppy-disk"></i> Save to Credit File
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if($selected && $history->isNotEmpty())
            <div class="card">
                <div class="card-header">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: #F4F5FB;">
                            <i class="ph ph-clock-counter-clockwise text-sm" style="color:#4E5186;"></i>
                        </div>
                        Assessment History
                    </h3>
                </div>
                <div class="card-body">
                    <ul class="space-y-2">
                        @foreach($history as $h)
                            <li class="flex items-center justify-between text-sm py-1 border-b border-gray-100">
                                <span class="text-gray-600">{{ $h->created_at->format('d M Y H:i') }}</span>
                                <span class="font-semibold" style="color:#4E5186;">{{ $h->score }} · {{ str_replace('_', ' ', $h->rating) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
    </div>

    <!-- Scorecard -->
    <div class="lg:col-span-2 space-y-6">
        @if(!$result)
            <div class="card">
                <div class="card-body py-16 text-center">
                    <i class="ph ph-gauge text-4xl mb-4" style="color:#d1d5db;"></i>
                    <h3 class="text-lg font-semibold text-gray-700">No assessment yet</h3>
                    <p class="text-sm text-gray-500 mt-2">Choose a client to see their score: paying on time, loans running now, ability to repay, saving, history with us and group support.</p>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-body">
                    <div class="flex flex-col md:flex-row md:items-center gap-6">
                        <!-- Gauge -->
                        <div class="relative w-40 h-40 mx-auto md:mx-0" style="--val: {{ $pct }};">
                            <svg viewBox="0 0 120 120" class="w-40 h-40 -rotate-90">
                                <circle cx="60" cy="60" r="52" fill="none" stroke="#e5e7eb" stroke-width="12" />
                                <circle cx="60" cy="60" r="52" fill="none"
                                    stroke="hsl({{ max(0, 120 - $pct * 1.2) }}, 70%, 40%)"
                                    stroke-width="12" stroke-linecap="round"
                                    stroke-dasharray="{{ $pct / 100 * 326.7 }} 326.7" />
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <span class="text-3xl font-bold" style="color:#4E5186;">{{ $pct }}</span>
                                <span class="text-xs uppercase tracking-wider" style="color:{{ $result['rating_class'] === 'green' ? '#15803d' : ($result['rating_class'] === 'teal' ? '#0f766e' : ($result['rating_class'] === 'amber' ? '#b45309' : '#b91c1c')) }};">{{ str_replace('_', ' ', $result['rating']) }}</span>
                            </div>
                        </div>
                        <div class="flex-1">
                            <div class="text-xs uppercase tracking-wider text-gray-400 mb-1">Recommendation</div>
                            <p class="text-lg font-semibold text-gray-800 leading-snug">{{ $result['recommendation'] }}</p>
                            <p class="text-xs text-gray-400 mt-2">Computed {{ \Carbon\Carbon::parse($result['computed_at'])->format('d M Y H:i') }} @if($result['loan_no']) · for application {{ $result['loan_no'] }}@endif</p>
                            @if(!empty($result['flags']))
                                <div class="mt-3 space-y-1">
                                    @foreach($result['flags'] as $flag)
                                        <div class="flex items-start gap-2 text-sm rounded-lg px-3 py-2" style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c;">
                                            <i class="ph ph-warning mt-0.5"></i>
                                            <span>{{ $flag }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- Factors -->
            <div class="card">
                <div class="card-header">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: #F4F5FB;">
                            <i class="ph ph-sliders-horizontal text-sm" style="color:#4E5186;"></i>
                        </div>
                        Scoring Factors
                    </h3>
                </div>
                <div class="card-body">
                    @foreach($result['factors'] as $factor)
                        <div class="mb-4 last:mb-0">
                            <div class="flex items-center justify-between mb-1">
                                <div>
                                    <span class="text-sm font-semibold text-gray-800">{{ $factor['label'] }}</span>
                                    <span class="text-xs text-gray-400 ml-2">{{ $factor['detail'] }}</span>
                                </div>
                                <span class="text-sm font-bold whitespace-nowrap" style="color:#4E5186;">{{ $factor['points'] === null ? 'Not scored' : $factor['points'].' / '.$factor['max'] }}</span>
                            </div>
                            <div class="w-full h-2 rounded-full bg-gray-200 overflow-hidden">
                                <div class="h-full rounded-full" style="width: {{ $factor['max'] ? $factor['points'] / $factor['max'] * 100 : 0 }}%; background:#6E72A8;"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

<style media="print">
    .kade-btn { display: none; }
</style>
@endsection