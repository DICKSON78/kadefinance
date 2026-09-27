<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks tenant access once a free trial subscription has expired.
 * Platform owners (super admins) and billing/live-account routes are exempt.
 */
class CheckTrialStatus
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->hasRole('super_admin') || $user->account_type === 'Super') {
            return $next($request);
        }

        if ($request->routeIs('billing.*', 'logout', 'users.profile', 'users.password')) {
            return $next($request);
        }

        $subscription = $user->institution?->currentSubscription()->first();

        if ($subscription && $subscription->isTrialExpired()) {
            return redirect()->route('billing.index')
                ->with('error', 'Your free trial has ended. Choose a plan to continue using KADEFinance.');
        }

        return $next($request);
    }
}