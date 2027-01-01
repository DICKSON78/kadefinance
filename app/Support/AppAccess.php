<?php

namespace App\Support;

use App\Models\AppRule;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who sees which app, and who installs them. Without a choice of the institution the
 * role decides, as in config/permissions.php. A choice for one person goes before that
 * of their role. A director and an auditor always see everything they have.
 */
class AppAccess
{
    /** Stands for installing and removing apps, beside the keys of the apps. */
    public const STORE = 'store';

    /** These follow the role alone: settings belong to whoever manages them, and the console to the platform. */
    private const FIXED = ['admin', 'saas'];

    /** @var array<int, Collection<int, AppRule>> */
    private array $rules = [];

    private bool $isOff = false;

    public function forget(): void
    {
        $this->rules = [];
    }

    /** What was chosen for this person: true, false, or null when their role decides. */
    public function choice(User $user, string $app): ?bool
    {
        if ($this->isOff || ! $user->institution_id || in_array($app, self::FIXED, true) || self::isFixed($user)) {
            return null;
        }
        $rules = $this->rulesOf($user->institution_id)->where('app_key', $app);
        if ($rules->isEmpty()) {
            return null;
        }
        if ($user->exists && $own = $rules->firstWhere('user_id', $user->id)) {
            return $own->allowed;
        }
        $codes = $user->roleCodes();
        $chosen = array_map(fn (string $code): ?bool => $rules->first(fn (AppRule $rule): bool => $rule->role?->code === $code)?->allowed, $codes);

        // With two roles, one that lets them in is enough.
        return match (true) {
            in_array(true, $chosen, true) => true,
            $chosen !== [] && ! in_array(null, $chosen, true) => false,
            default => null,
        };
    }

    public function isClosed(User $user, ?string $app): bool
    {
        return $app !== null && $this->choice($user, $app) === false;
    }

    /**
     * Abilities that a choice gives or takes besides those of the role.
     *
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public function adjust(User $user, array $abilities): array
    {
        if ($this->isOff || ! $user->institution_id || self::isFixed($user) || $this->rulesOf($user->institution_id)->isEmpty()) {
            return $abilities;
        }
        foreach ($this->rulesOf($user->institution_id)->pluck('app_key')->unique() as $app) {
            $ability = self::ability($app);
            if ($ability !== null && ($choice = $this->choice($user, $app)) !== null) {
                if ($choice) {
                    $abilities[] = $ability;
                } elseif ($app === self::STORE) {
                    $abilities = array_diff($abilities, [$ability]);
                }
            }
        }

        return array_values(array_unique($abilities));
    }

    /** What somebody has to be able to do before an app shows them anything; null when its pages are for all staff. */
    public static function ability(string $app): ?string
    {
        return $app === self::STORE ? 'apps.manage' : config("apps.{$app}.opens");
    }

    /** People whose view nobody narrows: a director answers for all of it, and an auditor has to see all of it. */
    public static function isFixed(User $user): bool
    {
        return $user->isSuperAdmin() || array_intersect(['director', 'auditor'], $user->roleCodes()) !== [];
    }

    public static function isFixedRole(Role $role): bool
    {
        return in_array($role->code, ['director', 'auditor', 'super_admin'], true);
    }

    /** @return array<string, array<string, mixed>> Apps that can be given or hidden here. */
    public static function choosable(Institution $institution): array
    {
        return array_filter(AppRegistry::forInstitutions(), fn (array $app, string $key): bool => ! in_array($key, self::FIXED, true) && $institution->appInstalled($key), ARRAY_FILTER_USE_BOTH);
    }

    /** Whether the role alone, without any choice, shows the app. */
    public function usual(User $user, string $app): bool
    {
        return $this->without(fn (): bool => $app === self::STORE ? $user->can('apps.manage') : $this->shows($user, $app));
    }

    public function shows(User $user, string $app): bool
    {
        // Everybody on the staff list has a page of their own there.
        return ($app === 'hr' && ! $this->isClosed($user, $app)) || AppRegistry::entries($app, $user) !== [];
    }

    /** Somebody who has only this role, to ask what it shows. */
    public static function sample(Role $role, int $institutionId): User
    {
        return (new User(['account_type' => 'Staff']))->forceFill(['institution_id' => $institutionId])->setRelation('roles', collect([$role]));
    }

    /** @param  \Closure(): bool  $ask */
    private function without(\Closure $ask): bool
    {
        $before = $this->isOff;
        $this->isOff = true;
        try {
            return $ask();
        } finally {
            $this->isOff = $before;
        }
    }

    /** @return Collection<int, AppRule> */
    private function rulesOf(int $institutionId): Collection
    {
        return $this->rules[$institutionId] ??= AppRule::withoutGlobalScopes()->where('institution_id', $institutionId)->with('role:id,code')->get();
    }
}
