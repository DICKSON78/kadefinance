<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Reads config/apps.php for everything that depends on it: which apps a user
 * may open, what is in their menus and which app a route belongs to.
 */
class AppRegistry
{
    /** @return array<string, array<string, mixed>> Apps an institution can have, in menu order. */
    public static function forInstitutions(): array
    {
        return array_filter(self::all(), fn (array $app) => ! ($app['platform'] ?? false));
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return collect(config('apps'))->sortBy('menu-order')->all();
    }

    public static function isCore(string $key): bool
    {
        return config("apps.{$key}.install") === 'core';
    }

    /**
     * Whether an app, or one of its screens, is for this kind of institution: `for` is
     * 'insurers' or 'lenders'; without it, everyone gets it.
     *
     * @param  array<string, mixed>  $item
     */
    public static function suits(array $item, ?Institution $institution): bool
    {
        return ($item['for'] ?? null) === null || $item['for'] === ($institution?->isInsurer() ? 'insurers' : 'lenders');
    }

    /** Whether the screen behind a route is for this kind of institution. A form counts as part of its screen. */
    public static function screenSuits(?string $route, Institution $institution): bool
    {
        $app = self::forRoute($route);

        return ! collect($app ? config("apps.{$app}.menu", []) : [])
            ->contains(fn (array $item) => isset($item['for']) && ($route === $item['route'] || str_starts_with((string) $route, $item['route'].'.') || str_starts_with((string) $route, $item['route'].'_')) && ! self::suits($item, $institution));
    }

    /** The app a route belongs to, or null for pages outside every app. */
    public static function forRoute(?string $route): ?string
    {
        foreach (config('apps') as $key => $app) {
            if ($route && Str::is($app['routes'], $route)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Apps the user can open now: installed, in the plan, and with at least one
     * screen the user is allowed to see. Each carries its `entries` and `url`.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function visibleTo(User $user): array
    {
        $institution = Tenant::institution();
        $apps = [];

        foreach (self::all() as $key => $app) {
            if (($app['platform'] ?? false) !== $user->isSuperAdmin()) {
                continue;
            }
            if (! ($app['platform'] ?? false) && ($institution ? ! $institution->appInstalled($key) : ! self::suits($app, null))) {
                continue;
            }

            $entries = app(AppAccess::class)->isClosed($user, $key) ? [] : self::entries($key, $user);
            if ($entries !== []) {
                $apps[$key] = $app + ['entries' => $entries, 'url' => route($entries[0]['route'])];
            }
        }

        return $apps;
    }

    /** @return list<array<string, mixed>> Menu entries of an app that open without choosing a record first. */
    public static function entries(string $key, User $user): array
    {
        $institution = Tenant::institution();

        return array_values(array_filter(
            config("apps.{$key}.menu", []),
            fn (array $item) => self::suits($item, $institution) && ! isset($item['scope']) && ! isset($item['action']) && self::mayOpen($item, $user),
        ));
    }

    /**
     * The route's own `can:` middleware decides, so a menu never offers a page
     * that would answer 403.
     *
     * @param  array<string, mixed>  $item
     */
    public static function mayOpen(array $item, User $user): bool
    {
        if (app(AppAccess::class)->isClosed($user, self::forRoute($item['route']))) {
            return false;
        }
        if (isset($item['can']) && ! Gate::forUser($user)->allows($item['can'])) {
            return false;
        }

        foreach (Route::getRoutes()->getByName($item['route'])?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && ! Gate::forUser($user)->allows(substr($middleware, 4))) {
                return false;
            }
            // A screen of another app shows only while that app is installed.
            if (is_string($middleware) && str_starts_with($middleware, 'app:') && Tenant::institution()?->appInstalled(substr($middleware, 4)) === false) {
                return false;
            }
            if ($middleware === 'super.admin' && ! $user->isSuperAdmin()) {
                return false;
            }
        }

        return true;
    }

    /** Whether an address of this site is outside every app that is closed to this person. */
    public static function reaches(string $url, User $user): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create(url($url)))->getName();
        } catch (HttpExceptionInterface) {
            return true;
        }

        return ! app(AppAccess::class)->isClosed($user, self::forRoute($route));
    }

    /** @return array<string, string> Plan features that unlock an app, with the app's name. */
    public static function planFeatures(): array
    {
        return collect(self::forInstitutions())->whereNotNull('feature')->pluck('name', 'feature')->all();
    }
}
