<?php

namespace App\Http\Middleware;

use App\Models\InstitutionSetting;
use App\Models\TillSession;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Where the director asks for it, a cashier handles cash only while their till is open. */
class RequireOpenTill
{
    public const SETTING = 'require_till';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $cash = in_array($request->input('payment_method') ?: 'Cash', ['Cash'], true);
        $institution = Tenant::institution();

        if ($cash && $institution?->appInstalled('accounting') && $user->can('till.use') && ! $user->isAdministrator()
            && InstitutionSetting::getValue($institution->id, self::SETTING) && ! TillSession::openFor($user)) {
            return back()->withErrors(['general' => 'Open your till before you handle cash: Accounting, Cashier Till.'])->withInput();
        }

        return $next($request);
    }
}
