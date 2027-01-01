@extends('layouts.app')

@section('title', 'App Store - FedhaDesk')

@section('content')
<x-page-head title="App Store" :subtitle="$platformMode ? 'Apps are installed separately for each institution' : $installedCount.' apps installed · '.$planName.' plan'">
    <x-slot:actions>
        @if($platformMode)
            <a href="{{ route('saas.apps') }}" class="kade-btn kade-btn-primary">Manage apps per institution</a>
        @else
            @can('users.manage')<a href="{{ route('users.access', ['show' => 'install']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-eye"></i> Who sees what</a>@endcan
            @can('billing.manage')<a href="{{ route('billing.index') }}" class="kade-btn kade-btn-outline">Compare plans</a>@endcan
        @endif
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    @foreach($apps as $app)
        <div class="card p-4 flex gap-4">
            <span class="app-mark app-mark-md" style="--c:{{ $app['available'] ? $app['color'] : '#9AA1B5' }}"><i class="ph-fill {{ $app['icon'] }}"></i></span>
            <div class="flex-1 min-w-0 flex flex-col">
                <h2 class="font-semibold">{{ $app['name'] }}</h2>
                <p class="text-sm text-gray-500 mt-0.5 flex-1">{{ $app['tagline'] }}</p>
                <details class="text-sm my-3">
                    <summary class="cursor-pointer text-[#4E5186]">{{ count($app['menu']) }} screens</summary>
                    <ul class="grid grid-cols-2 gap-x-3 gap-y-1 mt-2 text-gray-600">
                        @foreach($app['menu'] as $item)
                            <li>{{ $item['label'] }}</li>
                        @endforeach
                    </ul>
                </details>
                <div class="flex items-center justify-between gap-2 min-h-9">
                    @if($app['core'])
                        <span class="text-sm text-gray-500">Always on</span>
                    @elseif($platformMode)
                        <span class="text-sm text-gray-500">Set per institution</span>
                    @elseif(! $app['available'])
                        <span class="text-sm text-gray-500">Not in your plan</span>
                        @can('billing.manage')<a href="{{ route('billing.index') }}" class="kade-btn kade-btn-outline kade-btn-sm">Upgrade</a>@endcan
                    @else
                        <span class="badge {{ $app['installed'] ? 'badge-green' : 'badge-gray' }}">{{ $app['installed'] ? 'Installed' : 'Available' }}</span>
                        <form method="POST" action="{{ route('app.store.toggle', $app['key']) }}">
                            @csrf
                            <input type="hidden" name="installed" value="{{ $app['installed'] ? 0 : 1 }}">
                            <button type="submit" class="kade-btn kade-btn-sm {{ $app['installed'] ? 'kade-btn-outline' : 'kade-btn-primary' }}"
                                @if($app['installed']) data-confirm="Uninstall {{ $app['name'] }}? Its screens will be hidden for everyone. The data is kept and comes back when you install it again." @endif>
                                {{ $app['installed'] ? 'Uninstall' : 'Install' }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection
