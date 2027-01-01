<?php

namespace App\Http\Middleware;

use App\Support\AppAccess;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppInstalled
{
    /** Without a key it only keeps institutions out of apps that are not for their kind. */
    public function handle(Request $request, Closure $next, ?string $appKey = null): Response
    {
        $user = Auth::user();
        $institution = Tenant::institution();
        $app = config('apps.'.($appKey ?? AppRegistry::forRoute($request->route()?->getName())));

        if ($app && ! AppRegistry::suits($app, $institution) && ($institution || $app['for'] === 'insurers')) {
            $message = $institution ? "{$app['name']} is not for this kind of institution." : 'Choose an insurance company first.';

            return $request->expectsJson() || $request->is('api/*') ? response()->json(['ok' => false, 'message' => $message], 403) : redirect()->route('home')->with('error', $message);
        }
        if ($institution && ! AppRegistry::screenSuits($request->route()?->getName(), $institution)) {
            abort(403, 'This page is not for this kind of institution.');
        }
        if ($user && app(AppAccess::class)->isClosed($user, $appKey ?? AppRegistry::forRoute($request->route()?->getName()))) {
            $message = "{$app['name']} is not among the apps you were given. Ask your director.";

            return $request->expectsJson() || $request->is('api/*') ? response()->json(['ok' => false, 'message' => $message], 403) : abort(403, $message);
        }
        if ($appKey === null) {
            return $next($request);
        }

        if ($institution && ! $institution->appInstalled($appKey)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'ok' => false,
                    'message' => 'This app is not installed for your institution.',
                ], 403);
            }
            if (! $user->can('apps.manage')) {
                abort(403, 'This app is not installed for your institution. Ask your director to enable it.');
            }

            return redirect()->route('app.store.index')
                ->with('error', config("apps.{$appKey}.name").' is not installed. Install it from the App Store.');
        }

        return $next($request);
    }
}
