@extends('layouts.app')

@section('title', 'App Store - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-store"></i>
        </div>
        <div>
            <h1>App Store</h1>
            <p class="subtitle">{{ $platformMode ? 'Platform — apps are configured per tenant institution' : 'Install or uninstall mini-apps for your institution · Plan: ' . $planName }}</p>
        </div>
    </div>
    @if($platformMode)
        <div class="badge" style="background:#80002014; color:#800020; font-weight:600;">
            <i class="fas fa-cloud"></i> Platform
        </div>
    @else
        <div class="badge" style="background:#80002014; color:#800020; font-weight:600;">
            <i class="fas fa-cubes"></i> {{ $installedCount }} installed
        </div>
    @endif
</div>

@if($platformMode)
    <div class="card mb-6 px-6 py-5 flex items-center gap-4">
        <div class="section-icon"><i class="fas fa-globe"></i></div>
        <div>
            <p class="font-semibold text-gray-900">Super Admin view</p>
            <p class="text-sm text-gray-500 mt-0.5">Apps are enabled per tenant. Open an institution from the <a href="{{ route('saas.institutions') }}" class="font-semibold" style="color:#800020;">SaaS Console</a> to manage its installed apps and plan.</p>
        </div>
    </div>
@endif

@if(session('success'))
    <div class="mb-6 rounded-xl px-4 py-3" style="background:#f0fdf4; border:1px solid #bbf7d0;">
        <p class="text-sm" style="color:#15803d;"><i class="fas fa-circle-check"></i> {{ session('success') }}</p>
    </div>
@endif
@if(session('error'))
    <div class="mb-6 rounded-xl px-4 py-3" style="background:#fef2f2; border:1px solid #fecaca;">
        <p class="text-sm" style="color:#b91c1c;"><i class="fas fa-triangle-exclamation"></i> {{ session('error') }}</p>
    </div>
@endif

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
    @foreach($apps as $app)
        @php
            $state = $app['installed'] ? 'Installed' : ($app['available'] ? 'Available' : 'Plan required');
            $badge = $app['installed'] ? '#16a34a' : ($app['available'] ? '#800020' : '#9ca3af');
        @endphp
        <div class="card flex flex-col" style="{{ !$app['available'] ? 'opacity:.75;' : '' }}">
            <div class="card-header">
                <div class="flex items-start justify-between w-full">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl flex items-center justify-center" style="background: {{ $app['color'] }}14;">
                            <i class="fas {{ $app['icon'] }} text-lg" style="color:{{ $app['color'] }};"></i>
                        </div>
                        <div>
                            <h3 class="font-semibold text-gray-900">{{ $app['name'] }}
                                @if(($app['install'] ?? 'side') === 'core')
                                    <span class="text-xs font-normal text-gray-400">· core</span>
                                @endif
                            </h3>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold" style="background:{{ $badge }}1a; color:{{ $badge }};">
                                {{ $state }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body flex-1 flex flex-col">
                <p class="text-sm text-gray-500 mb-3 flex-1">{{ $app['tagline'] }}</p>
                <ul class="grid grid-cols-1 gap-1 mb-4 max-h-44 overflow-y-auto pr-1">
                    @foreach($app['menu'] as $item)
                        <li class="flex items-center gap-2 text-xs text-gray-600">
                            <i class="fas {{ $item['icon'] }} w-4 text-center" style="color:{{ $app['color'] }};"></i>
                            <span>{{ $item['label'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex items-center justify-between border-t border-gray-200 pt-3">
                    <span class="text-xs text-gray-400">{{ count($app['menu']) }} modules</span>
                    @if(($app['install'] ?? 'side') === 'core')
                        <span class="text-xs font-semibold text-gray-400">Always on</span>
                    @elseif($platformMode)
                        <span class="text-xs font-semibold text-gray-500"><i class="fas fa-lock"></i> Per institution</span>
                    @elseif($app['available'])
                        <form method="POST" action="{{ route('app.store.toggle', $app['key']) }}">
                            @csrf
                            <input type="hidden" name="installed" value="{{ $app['installed'] ? 0 : 1 }}">
                            <button type="submit" class="kade-btn {{ $app['installed'] ? 'kade-btn-outline' : '' }}"
                                style="{{ $app['installed'] ? 'color:#b91c1c; border-color:#fecaca;' : '' }}">
                                <i class="fas {{ $app['installed'] ? 'fa-arrow-down' : 'fa-plus' }}"></i>
                                {{ $app['installed'] ? 'Uninstall' : 'Install' }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('billing.index') }}" class="kade-btn kade-btn-outline">
                            <i class="fas fa-arrow-up"></i> Upgrade
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection