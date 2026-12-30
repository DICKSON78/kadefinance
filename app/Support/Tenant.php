<?php

namespace App\Support;

use App\Models\Institution;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

class Tenant
{
    /** The page that waits until the platform owner has chosen an institution. */
    public const WANTED = 'tenant_wanted_page';

    protected static ?int $tenantId = null;

    public static function set(?int $id): void
    {
        static::$tenantId = $id;
    }

    public static function clear(): void
    {
        static::$tenantId = null;
    }

    /**
     * Do something as if in this institution, and go back to where we were.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function runAs(int $id, callable $work): mixed
    {
        $before = static::$tenantId;
        static::$tenantId = $id;
        try {
            return $work();
        } finally {
            static::$tenantId = $before;
        }
    }

    public static function currentId(): ?int
    {
        if (static::$tenantId !== null) {
            return static::$tenantId;
        }

        $userId = Auth::user()?->institution_id;
        if ($userId) {
            return $userId;
        }
        $hq = session('hq_tenant_id');
        if ($hq) {
            return (int) $hq;
        }

        return null;
    }

    /**
     * The institution this page is about. The platform owner who has not chosen one is sent home and told so,
     * for "not found" would not say what is wrong.
     */
    public static function require(): int
    {
        if ($id = static::currentId()) {
            return $id;
        }
        if (request()->isMethod('GET') && ! request()->expectsJson()) {
            session([self::WANTED => ['url' => request()->fullUrl(), 'app' => AppRegistry::forRoute(request()->route()?->getName()), 'at' => now()->timestamp]]);
        }

        throw new HttpResponseException(request()->expectsJson()
            ? response()->json(['message' => 'Choose an institution first.'], 409)
            : redirect()->route('home'));
    }

    /** @return array{url: string, app: string|null, at: int}|null The page somebody just asked for without having chosen an institution. */
    public static function wanted(): ?array
    {
        $wanted = session(self::WANTED);

        return $wanted && $wanted['at'] > now()->subMinutes(10)->timestamp ? $wanted : null;
    }

    public static function institution(): ?Institution
    {
        $id = static::currentId();

        if ($id) {
            return Institution::find($id);
        }

        return null;
    }

    public static function idForCreate(): ?int
    {
        return static::currentId() ?? Institution::where('is_active', true)->value('id');
    }

    /** A name or code that is used once inside the institution; another institution may use the same one. */
    public static function unique(string $table, string $column = 'code'): Unique
    {
        return Rule::unique($table, $column)->where('institution_id', self::idForCreate());
    }

    /**
     * Validation rule: the row must exist and belong to the current institution.
     * The platform owner browsing without an institution is not restricted.
     */
    public static function exists(string $table, string $column = 'id'): Exists
    {
        $rule = Rule::exists($table, $column);
        $id = static::currentId();

        return $id ? $rule->where('institution_id', $id) : $rule;
    }

    /** Apply tenant scoping to a raw query builder, safely skipping when no tenant. */
    public static function applyScope($query, string $column = 'institution_id')
    {
        $id = static::currentId();
        if ($id) {
            return $query->where($column, $id);
        }

        return $query;
    }
}
