<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The platform owner runs the platform: institutions, plans, payments and apps. What an institution
 * keeps about its clients and its money belongs to that institution, so none of its pages open here.
 * Only what is listed is open; a page added later is closed until somebody writes it down.
 */
class PlatformOnly
{
    private const OPEN = [
        'saas.*', 'support.leave', 'support.look', 'support.file', 'billing.invoice.paid', 'settings.index', 'settings.save', 'settings.sms', 'settings.mail.check',
        // The people who run the platform; UserController keeps those of institutions out.
        'users.index', 'users.create', 'users.store', 'users.edit', 'users.update', 'users.destroy', 'users.two_factor.reset',
        // Their own account.
        'home', 'dashboard', 'logout', 'login.*', 'alerts.*', 'find', 'locations', 'drafts.*',
        'users.profile', 'users.details', 'users.password', 'users.photo', 'users.photo.*', 'users.two_factor.start', 'users.two_factor.confirm', 'users.two_factor.destroy', 'users.work_accounts.*',
    ];

    /** Records of the platform itself. */
    private const KINDS = ['institution', 'plan', 'sector', 'collateral-type'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        // Pages without a sign-in are open to everybody, and so to them.
        if (! $request->user()?->isSuperAdmin() || ! in_array('auth', $route?->gatherMiddleware() ?? [], true)
            || $request->routeIs(...self::OPEN) || ($request->routeIs('records.*') && in_array($route->parameter('kind'), self::KINDS, true))) {
            return $next($request);
        }

        abort(403, 'This page belongs to an institution. The platform looks after institutions, plans and payments, and does not open what they keep.');
    }
}
