<?php

namespace App\Http\Middleware;

use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Insurance\Customer;
use App\Services\Stamp;
use App\Support\Pictures;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages that the clients of an institution open themselves, without an account for staff. Everything
 * is tied to the institution in the address, and past the sign-in to one client only.
 */
class ClientPages
{
    /** Where the signed-in client is kept. */
    public const SESSION = 'client_page';

    /** The same for the customer of an insurance company. */
    public const INSURED_SESSION = 'insured_page';

    /** White letters can be read on each of them. */
    public const COLOURS = ['#2F5D5B' => 'Teal', '#1F3F8F' => 'Blue', '#6B2A8C' => 'Purple', '#9A2526' => 'Red', '#25663A' => 'Green', '#7A4310' => 'Brown', '#26292E' => 'Black'];

    private const IDLE_MINUTES = 30;

    /** @param  string  $page  apply or portal, as it is switched on in Settings, or insured for an insurance company; `client` asks for a sign-in too. */
    public function handle(Request $request, Closure $next, string $page, string $who = 'anyone'): Response
    {
        $institution = Institution::where('code', $request->route('code'))->where('is_active', true)->first();
        $isInsured = $page === 'insured';
        abort_if(! $institution || $institution->isInsurer() !== $isInsured || InstitutionSetting::getValue($institution->id, $isInsured ? 'portal_on' : $page.'_on') !== '1' || $institution->currentSubscription()->first()?->isLapsed(), 404);

        Tenant::set($institution->id);
        app()->setLocale(in_array($request->session()->get('client_page_language'), ['en', 'sw'], true) ? $request->session()->get('client_page_language') : 'sw');
        $request->attributes->set('institution', $institution);
        View::share(['institution' => $institution, 'pages' => $isInsured ? 'insured' : 'portal', 'portalOn' => InstitutionSetting::getValue($institution->id, 'portal_on') === '1', 'client' => null,
            'logo' => Pictures::data(Stamp::letterhead($institution->id)['logo']), 'colour' => InstitutionSetting::getValue($institution->id, 'portal_colour') ?: array_key_first(self::COLOURS)]);

        if ($who === 'client') {
            $kept = $isInsured ? self::INSURED_SESSION : self::SESSION;
            $known = $request->session()->get($kept);
            $client = ($known['institution'] ?? null) === $institution->id && $known['at'] > now()->subMinutes(self::IDLE_MINUTES)->timestamp
                ? ($isInsured ? Customer::find($known['client']) : Client::where('is_active', true)->find($known['client'])) : null;
            if (! $client) {
                $request->session()->forget($kept);

                return redirect()->route($isInsured ? 'insured.sign_in' : 'portal.sign_in', $institution->code);
            }
            $request->session()->put($kept.'.at', now()->timestamp);
            $request->attributes->set('client', $client);
            View::share($isInsured ? 'insured' : 'client', $client);
        }

        $response = $next($request);
        // Somebody else may use the same phone or computer next.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
