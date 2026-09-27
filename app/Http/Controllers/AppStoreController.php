<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppStoreController extends Controller
{
    protected function institution(): ?Institution
    {
        return Tenant::institution() ?? Auth::user()?->institution;
    }

    public function index(Request $request)
    {
        $institution = $this->institution();
        $registry = config('apps');

        $apps = collect($registry)->map(function ($app, $key) use ($institution) {
            $available = ($app['install'] ?? 'side') === 'core'
                ? true
                : ($institution
                    ? ($app['feature'] === null || $institution->isFeatureEnabled($app['feature']))
                    : true);
            return array_merge([
                'key' => $key,
                'installed' => $institution ? $institution->appInstalled($key) : false,
                'available' => $available,
            ], $app);
        })->sortBy('menu-order')->values();

        return view('app_store.index', [
            'apps' => $apps,
            'planName' => $institution?->plan()?->name ?? 'Platform',
            'installedCount' => $apps->where('installed', true)->count(),
            'platformMode' => $institution === null,
        ]);
    }

    public function toggle(Request $request, string $appKey)
    {
        $request->validate(['installed' => ['required', 'in:0,1,true,false']]);

        $institution = $this->institution();
        if (! $institution) {
            return back()->with('error', 'Apps are managed per institution. Open a tenant from the SaaS Console to change its apps.');
        }

        if (! config('apps.' . $appKey)) {
            abort(404);
        }

        $install = filter_var($request->input('installed'), FILTER_VALIDATE_BOOL);
        $institution?->toggleApp($appKey, $install);

        return back()->with('success', ($install ? 'Installed' : 'Uninstalled') . ' app: ' . config('apps.' . $appKey . '.name'));
    }
}