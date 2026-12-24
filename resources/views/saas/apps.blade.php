@extends('layouts.app')

@section('title', 'App Catalogue')

@section('content')
<div class="space-y-6">
    <x-page-head icon="ph-storefront" icon-tone="gold" title="App Catalogue" subtitle="Platform control — install or remove an app for any institution" />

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
                            $installedNames = $installed[$key] ?? [];
                            $isCore = ($app['install'] ?? 'side') === 'core';
                        @endphp
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="app-mark app-mark-md" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}"></i></span>
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $app['name'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $app['tagline'] }}</p>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge badge-blue">{{ $app['group'] }}</span></td>
                            <td>
                                @if($isCore)
                                    <span class="badge badge-gray">Core — always on</span>
                                @else
                                    @forelse ($installedNames as $name)
                                        <span class="badge badge-green">{{ $name }}</span>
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