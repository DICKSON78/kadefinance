@extends('layouts.app')

@section('title', 'BOT MSP2 Returns - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-invoice"></i>
        </div>
        <div>
            <h1>BOT MSP2 Returns</h1>
            <p class="subtitle">Bank of Tanzania Recommended Reporting Tool — statutory quarterly returns (MSP2_01 – MSP2_10)</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">Year</label>
                <x-form.select name="year">
                    @foreach (range(now()->year, now()->year - 4) as $y)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Quarter</label>
                <x-form.select name="quarter">
                    @foreach (['1' => 'Q1 (Jan–Mar)', '2' => 'Q2 (Apr–Jun)', '3' => 'Q3 (Jul–Sep)', '4' => 'Q4 (Oct–Dec)'] as $k => $v)
                        <option value="{{ $k }}" {{ $quarter == $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div class="ml-auto flex gap-2">
                @if($botReturn->isSubmitted())
                    <span class="badge badge-green"><i class="ph ph-lock-simple"></i> SUBMITTED</span>
                    @if($canSubmit)
                    <form method="POST" action="{{ route('compliance.bot.reopen', $botReturn) }}">
                        @csrf
                        <button class="kade-btn kade-btn-outline"><i class="ph ph-lock-simple-open"></i> Reopen</button>
                    </form>
                    @endif
                @else
                    <span class="badge badge-amber"><i class="ph ph-pencil-simple"></i> DRAFT</span>
                    @if($canSubmit && ! $signing)
                    <form method="POST" action="{{ route('compliance.bot.submit', $botReturn) }}">
                        @csrf
                        <button class="kade-btn kade-btn-primary"><i class="ph ph-export"></i> Submit Return</button>
                    </form>
                    @endif
                @endif
            </div>
        </form>
    </div>
</div>

@includeWhen($signing, 'signings._steps', ['state' => $signing, 'what' => 'BOT return '.$botReturn->quarterLabel()])
@if(!$botReturn->isSubmitted())
<div class="card mb-6 no-print p-4 text-sm text-amber-800" style="background:#fef3c7;border-color:#fde68a;">
    <i class="ph ph-info"></i>
    Draft in progress — figures are stored as entered. {{ $signing ? 'Sign once all ten returns are complete. The last signature submits them.' : 'Submit once all ten returns are complete; only an administrator or director can submit.' }}
</div>
@endif

<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    @foreach ($stats as $id => $st)
        @php $sc = $st['schema']; @endphp
        <div class="card p-5 flex flex-col gap-3">
            <div class="flex items-start justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="font-semibold text-gray-900">{{ $sc['title'] }}</h3>
                        @if($st['done'])
                            <span class="badge badge-green"><i class="ph ph-check"></i> Complete</span>
                        @else
                            <span class="badge badge-amber">Pending</span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mt-1">{{ $sc['subtitle'] }}</p>
                </div>
                <span class="text-xs font-mono text-gray-400">{{ $sc['id'] }}</span>
            </div>

            <div class="flex items-center gap-2 text-xs text-gray-500">
                <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full" style="width:{{ $st['done'] ? 100 : 0 }}%; background:#166534;"></div>
                </div>
                <span class="whitespace-nowrap">{{ $sc['kind'] === 'single' ? ($st['done'] ? 'Filled' : 'Not started') : $st['filled'] . ' line(s) recorded' }}</span>
            </div>

            <div class="flex gap-2">
                @if(!$botReturn->isSubmitted())
                <a href="{{ route('compliance.bot.editor', ['report' => $sc['id'], 'year' => $year, 'quarter' => $quarter]) }}" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-pencil-simple"></i> Enter Data</a>
                @endif
                <a href="{{ route('compliance.bot.print', ['report' => $sc['id'], 'year' => $year, 'quarter' => $quarter]) }}" data-look="{{ $paperKind }}" data-look-url="{{ route('compliance.bot.print', ['report' => $sc['id'], 'year' => $year, 'quarter' => $quarter] + $paperView) }}" data-look-name="{{ $sc['id'] }} return" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-printer"></i> Print / PDF</a>
            </div>
        </div>
    @endforeach
</div>

<p class="text-xs text-gray-400 mt-6">
    Reporting period: {{ $botReturn->periodStart()->format('d M Y') }} – {{ $botReturn->periodEnd()->format('d M Y') }}
    @if($botReturn->isSubmitted() && $botReturn->submittedBy)
        · Submitted by {{ $botReturn->submittedBy->name }} on {{ $botReturn->submitted_at?->format('d M Y H:i') }}
    @endif
</p>
@endsection