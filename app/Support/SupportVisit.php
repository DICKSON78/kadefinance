<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\Role;
use App\Models\SupportVisitor;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Which institution the platform owner has open, and with the eyes of which role. Kept in the session and nowhere else. */
class SupportVisit
{
    private const INSIDE = 'support_inside';

    private const ROLE = 'support_role';

    public static function begin(Request $request, Institution $institution): void
    {
        $request->session()->put(self::INSIDE, $institution->id);
        $request->session()->forget(self::ROLE);
    }

    public static function look(Request $request, Role $role): void
    {
        $request->session()->put(self::ROLE, $role->id);
    }

    public static function end(Request $request): ?Institution
    {
        $request->session()->forget(self::ROLE);

        return Institution::find($request->session()->pull(self::INSIDE));
    }

    /** Only a platform owner can have one; a session value alone opens nothing. */
    public static function institution(Request $request, ?User $user): ?Institution
    {
        return $user?->isSuperAdmin() && $request->hasSession() && $request->session()->has(self::INSIDE)
            ? Institution::find($request->session()->get(self::INSIDE)) : null;
    }

    public static function visitor(Request $request, User $owner, Institution $institution): SupportVisitor
    {
        $roles = self::roles($institution);

        return SupportVisitor::of($owner, $institution, $roles->firstWhere('id', $request->session()->get(self::ROLE)) ?? $roles->firstWhere('code', 'director')
            ?? new Role(['code' => 'director', 'name' => 'Director', 'is_active' => true]));
    }

    /** @return Collection<int, Role> Roles whose pages can be looked at, the director first. */
    public static function roles(Institution $institution): Collection
    {
        return Role::withoutGlobalScopes()->where('is_active', true)->whereNotIn('code', ['super_admin', ...Abilities::hiddenRoles($institution)])
            ->where(fn ($query) => $query->whereNull('institution_id')->orWhere('institution_id', $institution->id))
            ->orderByRaw("code = 'director' desc")->orderBy('name')->get();
    }
}
