<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser rules for every page: no framing by other sites, no guessing of file types, https once used, and nothing
 * is loaded from or sent to an address that is not named here.
 */
class SecurityHeaders
{
    private const ICONS = 'https://cdn.jsdelivr.net/npm/@phosphor-icons/';

    private const CHARTS = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach ([
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(self), geolocation=(self), microphone=(), payment=(), usb=(), serial=(), bluetooth=(), midi=(), browsing-topics=()',
        ] as $name => $value) {
            $response->headers->set($name, $value);
        }
        // Sound and the screen of the computer are open in the room of an online meeting only.
        if ($request->attributes->has('video')) {
            $response->headers->set('Permissions-Policy', str_replace('microphone=()', 'microphone=(self), display-capture=(self)', (string) $response->headers->get('Permissions-Policy')));
        }
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            // A page that shows somebody else's file or letter brings its own, tighter rules.
            if (! $response->headers->has('Content-Security-Policy') && ! Vite::isRunningHot()) {
                $response->headers->set('Content-Security-Policy', $this->rules($request));
            }
            // On a shared computer the Back button must not show the clients again after signing out.
            if ($request->hasSession() && Auth::check()) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }
        }

        return $response;
    }

    private function rules(Request $request): string
    {
        // Only a message that is being written may show pictures of other sites, those the writer put in.
        $pictures = "'self' data: blob:".($request->is('campaigns*') ? ' https:' : '');

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' ".self::CHARTS,
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com ".self::ICONS,
            "font-src 'self' data: https://fonts.gstatic.com ".self::ICONS,
            "img-src {$pictures}",
            "connect-src 'self'",
            "frame-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
