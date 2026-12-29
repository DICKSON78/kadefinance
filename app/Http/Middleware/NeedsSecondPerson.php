<?php

namespace App\Http\Middleware;

use App\Services\Approvals;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NeedsSecondPerson
{
    public function __construct(private readonly Approvals $approvals) {}

    public function handle(Request $request, Closure $next): Response
    {
        $institution = Tenant::institution();

        return $this->approvals->isNeeded($request, $institution)
            ? $this->approvals->hold($request, $institution, fn () => $next($request))
            : $next($request);
    }
}
