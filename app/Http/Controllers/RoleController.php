<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Support\Abilities;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Roles that an institution makes for itself, next to the ones everybody has. */
class RoleController extends Controller
{
    public function index(): View
    {
        abort_unless(Tenant::currentId() !== null, 404);
        $here = fn ($users) => $users->where('institution_id', Tenant::currentId());

        return view('users.roles', [
            'own' => Role::ownedBy(Tenant::currentId())->with('permissions')->withCount(['users' => $here])->orderBy('name')->get(),
            'standard' => Role::whereNull('institution_id')->where('is_active', true)->whereNotIn('code', ['super_admin', ...Abilities::hiddenRoles(Tenant::institution())])->withCount(['users' => $here])->orderBy('id')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(Tenant::currentId() !== null, 404);
        // Start from a role that exists, and change what is different.
        $from = Role::visibleTo(Tenant::currentId())->find($request->integer('from'));

        return $this->form(new Role(['is_active' => true]), $from ? Abilities::ofRole($from) : []);
    }

    public function edit(Role $role): View
    {
        $this->ensureOwn($role);

        return $this->form($role, Abilities::ofRole($role));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Tenant::currentId() !== null, 404);

        return $this->save($request, new Role(['code' => 'own_'.Tenant::currentId().'_'.Str::lower(Str::random(10)), 'is_system' => false]));
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureOwn($role);

        return $this->save($request, $role);
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->ensureOwn($role);
        if ($role->users()->exists()) {
            return back()->withErrors(['general' => 'Somebody still has this role. Give them another one first.']);
        }
        AuditLog::record('DELETE', $role, $role->name, 'Removed the role '.$role->name);
        $role->delete();

        return redirect()->route('users.roles')->with('success', $role->name.' is removed.');
    }

    private function save(Request $request, Role $role): RedirectResponse
    {
        $mine = $this->mine();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where(fn ($roles) => $roles->where(fn ($either) => $either->whereNull('institution_id')->orWhere('institution_id', Tenant::currentId())))->ignore($role)],
            'description' => ['nullable', 'string', 'max:255'], 'abilities' => ['required', 'array', 'min:1'], 'abilities.*' => ['string', Rule::in($mine)],
        ], ['abilities.required' => 'Choose what this role may do.', 'abilities.*.in' => 'You can only give what you may do yourself.']);
        // What somebody else gave, and this person may not, stays as it was.
        $kept = $role->exists ? array_diff(Abilities::ofRole($role), $mine) : [];
        $abilities = array_values(array_unique([...$data['abilities'], ...$kept]));

        DB::transaction(function () use ($role, $data, $request, $abilities): void {
            $isNew = ! $role->exists;
            $role->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $isNew || $request->boolean('is_active'), 'institution_id' => Tenant::currentId()])->save();
            $role->permissions()->delete();
            $role->permissions()->createMany(array_map(fn (string $ability) => ['module' => Str::before($ability, '.'), 'permission' => $ability], $abilities));
            AuditLog::record($isNew ? 'CREATE' : 'UPDATE', $role, $role->name, $role->name.' may: '.Str::limit(implode(', ', $abilities), 200));
        });

        return redirect()->route('users.roles')->with('success', $role->name.' is saved.');
    }

    /** @param  list<string>  $chosen */
    private function form(Role $role, array $chosen): View
    {
        return view('users.role', ['role' => $role, 'chosen' => old('abilities', $chosen), 'groups' => Abilities::groups(Tenant::institution()), 'mine' => $this->mine()]);
    }

    /** @return list<string> */
    private function mine(): array
    {
        return array_values(array_intersect(Abilities::names(Tenant::institution()), Abilities::of(request()->user())));
    }

    private function ensureOwn(Role $role): void
    {
        abort_unless($role->institution_id !== null && $role->institution_id === Tenant::currentId(), 404);
    }
}
