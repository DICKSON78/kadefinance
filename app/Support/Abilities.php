<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\Role;
use App\Models\User;

/** What roles may do: the standard ones as in config/permissions.php, the own ones of an institution as it chose. */
class Abilities
{
    /** Never part of a role that an institution makes. */
    private const PLATFORM = ['platform.manage'];

    /** @return list<string> */
    public static function ofRole(Role $role): array
    {
        if ($role->institution_id) {
            return $role->is_active ? array_values(array_diff(array_intersect($role->permissions->pluck('permission')->all(), array_keys(config('permissions'))), self::PLATFORM)) : [];
        }

        return self::ofCodes([$role->code]);
    }

    /** @return list<string> */
    public static function of(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return array_keys(config('permissions'));
        }
        $own = $user->roles->whereNotNull('institution_id')
            // A role of another institution gives nothing here.
            ->where('institution_id', $user->institution_id);

        return app(AppAccess::class)->adjust($user, array_values(array_unique([...self::ofCodes($user->roleCodes()), ...$own->flatMap(fn (Role $role) => self::ofRole($role))])));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function ofCodes(array $codes): array
    {
        return array_keys(array_filter(config('permissions'), fn (array $roles) => array_intersect($codes, $roles) !== []));
    }

    /** @return array<string, array<string, string>> Group => ability => name, as far as this kind of institution has them. */
    public static function groups(?Institution $institution): array
    {
        $kind = $institution?->isInsurer() ? 'insurers' : 'lenders';

        return collect(config('ability_names'))->filter(fn (array $group) => ($group['for'] ?? $kind) === $kind)->map(fn (array $group) => array_diff_key($group, ['for' => 1]))->all();
    }

    /** @return list<string> */
    public static function names(?Institution $institution): array
    {
        return array_keys(array_merge(...array_values(self::groups($institution))));
    }

    /** @return list<string> Standard roles that this kind of institution has no work for. */
    public static function hiddenRoles(?Institution $institution): array
    {
        return $institution?->isInsurer() ? ['loan_officer'] : ['underwriter', 'claims_officer'];
    }

    /** Nobody may hand out, or take over, more than they have. */
    public static function covers(User $user, Role|User $other): bool
    {
        return array_diff($other instanceof User ? self::of($other) : self::ofRole($other), self::of($user)) === [];
    }
}
