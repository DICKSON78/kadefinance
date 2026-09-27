<?php

namespace App\Http\Middleware;

use App\Models\Institution;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppInstalled
{
    public function handle(Request $request, Closure $next, string $appKey): Response
    {
        $user = Auth::user();
        // HQ platform owner (no own institution): gate by the institution they are browsing.
        $institution = $user?->institution;
        if (! $institution && $user && ($user->hasRole('super_admin') || $user->account_type === 'Super') && session('hq_tenant_id')) {
            $institution = Institution::find(session('hq_tenant_id'));
        }

        if ($institution && ! $institution->appInstalled($appKey)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'This app is not installed for your institution.',
                ], 403);
            }
            if ($request->is('apps*')) {
                return $next($request);
            }
            return redirect()->route('app.store.index')
                ->with('error', "The \"{$appKey}\" app is not installed. Enable it from the App Store.");
        }

        return $next($request);
    }
}