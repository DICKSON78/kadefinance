<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route group to SaaS platform owners (super_admin role or 'Super' account type).
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && ($user->hasRole('super_admin') || $user->account_type === 'Super'), 403);

        return $next($request);
    }
}