@extends('layouts.app')

@section('title', 'App Catalogue')

@section('content')
@php
    $byKey = $rows->where('installed')->groupBy('app_key')->map(fn ($g) => $g->pluck('institution_id')->unique());
    $instByName = $institutions->keyBy('id');
@endphp
<div class="space-y-6">
    <x-page-head icon="fa-store" icon-tone="gold" title="App Catalogue" subtitle="Platform control — install or remove any mini-app for any tenant" />

    <div class="card">
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>App</th>
                        <th>Group</th>
                        <th>Installed in</th>
                        <th class="text-right">Manage</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($catalogue as $key => $app)
                        @php
                            $installedIds = $byKey[$key] ?? collect();
                            $installedNames = $installedIds->map(fn ($id) => $instByName[$id]->name ?? $id);
                            $isCore = ($app['install'] ?? 'side') === 'core';
                        @endphp
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="stat-icon"><i class="fas {{ $app['icon'] }}" style="color:{{ $app['color'] }};"></i></div>
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $app['name'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $app['tagline'] }}</p>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge badge-blue">{{ $app['group'] }}</span></td>
                            <td>
                                @if($isCore)
                                    <span class="badge bg-gray-200 text-gray-700">Core — always on</span>
                                @else
                                    @forelse ($installedNames as $name)
                                        <span class="badge bg-green-100 text-green-800">{{ $name }}</span>
                                    @empty
                                        <span class="text-sm text-gray-400">Not installed anywhere</span>
                                    @endforelse
                                @endif
                            </td>
                            <td class="text-right">
                                @unless($isCore)
                                <form method="POST" action="{{ route('saas.apps.toggle') }}" class="inline-flex items-center gap-2 justify-end">
                                    @csrf
                                    <input type="hidden" name="app_key" value="{{ $key }}">
                                    <x-form.select name="institution_id" style="width:220px;">
                                        <option value="">Select institution...</option>
                                        @foreach ($institutions as $institution)
                                            <option value="{{ $institution->id }}">{{ $institution->name }}</option>
                                        @endforeach
                                    </x-form.select>
                                    <button type="submit" name="installed" value="1" class="kade-btn kade-btn-primary">Install</button>
                                    <button type="submit" name="installed" value="0" class="kade-btn kade-btn-outline">Remove</button>
                                </form>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection