<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Whoever audits the books may not also keep them: an auditor can open pages, and change only findings and their own account. */
class AuditorsOnlyLook
{
    private const OPEN = ['audit.*', 'logout', 'login.*', 'users.password', 'users.details', 'users.photo.*', 'users.two_factor.start', 'users.two_factor.confirm', 'users.two_factor.destroy', 'users.work_accounts.*', 'alerts.read', 'files.locks.open', 'files.locks.close', 'meet.answer', 'meet.enter', 'meet.pulse', 'meet.leave', 'meet.minutes', 'meet.promise', 'portal.language', 'support.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $request->user()?->isAuditor() && ! $request->routeIs(...self::OPEN)) {
            $message = 'An auditor looks at the records and does not change them. Write a finding instead.';

            return $request->expectsJson() ? response()->json(['message' => $message], 403) : back()->withErrors(['general' => $message]);
        }

        return $next($request);
    }
}
