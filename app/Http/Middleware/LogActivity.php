<?php

namespace App\Http\Middleware;

use App\Models\SystemLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class LogActivity
{
    private const SKIP_PATHS = [
        'admin/logs',
        'admin/system-logs',
        'admin/audit',
        'up',
        'login',
        'logout',
        'broadcasting',
        'horizon',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();

        if (! $user) {
            return;
        }

        $path = $request->path();

        foreach (self::SKIP_PATHS as $skip) {
            if ($path === $skip || str_starts_with($path, $skip . '/')) {
                return;
            }
        }

        if ($request->isMethod('GET') && $response->getStatusCode() >= 400) {
            return;
        }

        $ua     = $request->header('User-Agent', '');
        [$browser, $version, $os] = self::parseUserAgent($ua);

        $routeName = Route::currentRouteName();
        $method    = $request->method();

        $activity = $method === 'GET'
            ? ($routeName ? 'Viewed: ' . str_replace('.', ' / ', $routeName) : 'Viewed: /' . $path)
            : 'Performed ' . $method . ' on /' . $path;

        SystemLog::create([
            'user_id'         => $user->id,
            'username'        => $user->name,
            'institution_id'  => $user->institution_id,
            'activity'        => substr($activity, 0, 255),
            'method'          => $method,
            'path'            => $path,
            'browser'         => $browser,
            'browser_version' => $version,
            'os'              => $os,
            'ip_address'      => $request->ip(),
            'status'          => in_array($response->getStatusCode(), [200, 201, 302, 304]) ? 'success' : (string) $response->getStatusCode(),
        ]);
    }

    private static function parseUserAgent(string $ua): array
    {
        $browser = 'Unknown';
        $version = '';
        $os      = 'Unknown';

        if (preg_match('/Edg\/([\d.]+)/', $ua, $m)) {
            $browser = 'Edge';
            $version = $m[1];
        } elseif (preg_match('/OPR\/([\d.]+)/', $ua, $m)) {
            $browser = 'Opera';
            $version = $m[1];
        } elseif (preg_match('/Firefox\/([\d.]+)/', $ua, $m)) {
            $browser = 'Firefox';
            $version = $m[1];
        } elseif (preg_match('/Chrome\/([\d.]+)/', $ua, $m)) {
            $browser = 'Chrome';
            $version = $m[1];
        } elseif (preg_match('/Safari\/([\d.]+)/', $ua, $m)) {
            $browser = 'Safari';
            $version = $m[1];
        }

        if (preg_match('/(Windows NT [\d.]+)/', $ua, $m)) {
            $os = $m[1];
        } elseif (preg_match('/(Android|iOS|Mac OS X|Linux|Ubuntu)/', $ua, $m)) {
            $os = $m[1];
        }

        return [$browser, $version, $os];
    }
}