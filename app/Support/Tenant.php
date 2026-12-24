<?php

namespace App\Support;

use App\Models\Institution;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class Tenant
{
    protected static ?int $tenantId = null;

    public static function set(?int $id): void
    {
        static::$tenantId = $id;
    }

    public static function clear(): void
    {
        static::$tenantId = null;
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
