<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppInstalled
{
    public function handle(Request $request, Closure $next, string $appKey): Response
    {
        $user = Auth::user();
        $institution = Tenant::institution();

        if ($institution && ! $institution->appInstalled($appKey)) {
            if ($request->expectsJson()) {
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
