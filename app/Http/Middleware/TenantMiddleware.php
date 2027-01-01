<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TenantMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // The platform owner stands outside every institution.
        Tenant::set($user?->isSuperAdmin() ? null : $user?->institution_id);

        return $next($request);
    }
}
