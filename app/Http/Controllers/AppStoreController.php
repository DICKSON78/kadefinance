<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Services\Alerts;
use App\Support\AppRegistry;
use App\Support\AppSetup;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AppStoreController extends Controller
{
    /** The home screen: every app the user can open now. */
    public function home(Alerts $alerts): View
    {
        return view('app_store.home', [
            'apps' => AppRegistry::visibleTo(Auth::user()),
            'institution' => Tenant::institution(),
            'waiting' => $alerts->waitingFor(Auth::user()),
            // A page about one institution was opened without one: they are offered here.
            'wanted' => $wanted = Tenant::currentId() === null && Auth::user()->isSuperAdmin() ? Tenant::wanted() : null,
            'choices' => $wanted ? Institution::where('is_active', true)->orderBy('name')->get()->filter(fn (Institution $one) => ! $wanted['app'] || AppRegistry::suits(config('apps.'.$wanted['app']), $one)) : collect(),
        ]);
    }

    public function index(): View
    {
        $institution = Tenant::institution();

        $apps = collect(AppRegistry::forInstitutions())->filter(fn (array $app) => ! $institution || AppRegistry::suits($app, $institution))->map(fn (array $app, string $key) => $app + [
            'key' => $key,
            'core' => AppRegistry::isCore($key),
            'installed' => $institution?->appInstalled($key) ?? false,
            'available' => ! $institution || $app['feature'] === null || $institution->isFeatureEnabled($app['feature']),
        ])->values();

        return view('app_store.index', [
            'apps' => $apps,
            'planName' => $institution?->plan()?->name ?? 'Platform',
            'installedCount' => $apps->where('installed', true)->count(),
            'platformMode' => $institution === null,
        ]);
    }

    public function toggle(Request $request, string $appKey): RedirectResponse
    {
        $request->validate(['installed' => ['required', 'in:0,1,true,false']]);

        $institution = Tenant::institution();
        if (! $institution) {
            return back()->with('error', 'Choose a tenant first; apps are installed per institution.');
        }

        $app = AppRegistry::forInstitutions()[$appKey] ?? abort(404);
        abort_unless(AppRegistry::suits($app, $institution), 404);
        if (AppRegistry::isCore($appKey)) {
            return back()->with('error', $app['name'].' is part of the core and is always on.');
        }

        $install = $request->boolean('installed');
        if ($install && $app['feature'] && ! $institution->isFeatureEnabled($app['feature'])) {
            return redirect()->route('billing.index')->with('error', $app['name'].' is not in your plan. Upgrade to install it.');
        }

        $institution->toggleApp($appKey, $install);
        if ($install) {
            AppSetup::run($institution);
        }

        AuditLog::create([
            'user_id' => Auth::id(), 'username' => Auth::user()->username,
            'action' => $install ? 'INSTALL' : 'UNINSTALL', 'entity_type' => 'App',
            'entity_code' => $appKey, 'summary' => $app['name'].($install ? ' installed' : ' uninstalled; its data is kept'),
            'institution_id' => $institution->id,
        ]);

        // A new app opens at once on its overview.
        $url = $install ? (AppRegistry::visibleTo($request->user())[$appKey]['url'] ?? null) : null;

        return ($url ? redirect()->to($url) : back())->with('success', $app['name'].($install ? ' installed.' : ' uninstalled. Its data is kept.'));
    }
}
