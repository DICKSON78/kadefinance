<?php

namespace App\Http\Middleware;

use App\Support\AppRegistry;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an institution to what it has paid for: a lapsed trial or plan leaves
 * only billing open, and a deactivated institution is signed out. The platform
 * owner is exempt, but must choose a tenant before changing tenant records.
 */
class CheckTrialStatus
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            return $this->changesUnknownTenant($request)
                ? back()->with('error', 'Choose a tenant at the top of the page before making changes.')
                : $next($request);
        }

        if ($user->institution && ! $user->institution->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Your institution\'s account is not active. Contact KADEFinance support.']);
        }

        if ($request->routeIs('billing.*', 'logout', 'users.profile', 'users.password')) {
            return $next($request);
        }

        $subscription = $user->institution?->currentSubscription()->first();

        if ($subscription?->isLapsed()) {
            $what = $subscription->status === 'Trial' ? 'free trial' : 'paid plan';
            abort_unless($user->can('billing.manage'), 403, "Your institution's {$what} has ended. Ask your director to renew it.");

            return redirect()->route('billing.index')
                ->with('error', "Your {$what} has ended. Your data is safe; choose or renew a plan to continue.");
        }

        return $next($request);
    }

    private function changesUnknownTenant(Request $request): bool
    {
        $app = AppRegistry::forRoute($request->route()?->getName());

        return ! $request->isMethodSafe()
            && ! in_array($app, [null, 'admin', 'saas'], true)
            && Tenant::currentId() === null;
    }
}
