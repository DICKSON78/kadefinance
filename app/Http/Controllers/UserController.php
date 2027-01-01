<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Services\ListCards;
use App\Services\RecordKeeper;
use App\Services\SubscriptionService;
use App\Services\TwoFactor;
use App\Support\Abilities;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index(Request $request)
    {
        // The platform sees its own people only; the staff of an institution belong to that institution.
        $query = User::with(['branch'])->where('institution_id', Tenant::currentId());

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('username', 'like', "%{$request->search}%")
                ->orWhere('name', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%"));
        }

        $users = $query->orderByDesc('id')->listing();

        return view('users.index', compact('users') + ['cards' => app(ListCards::class)->users(Tenant::currentId())]);
    }

    public function create()
    {
        $roles = $this->assignableRoles()->orderBy('name')->get();
        $branches = Tenant::currentId() ? Branch::where('is_active', true)->get() : collect();

        return view('users.create', ['user' => new User, 'roles' => $roles, 'branches' => $branches, 'editing' => false]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:50', 'unique:users'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', 'required_if_accepted:branch_only', Tenant::exists('branches')],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
            'approval_limit' => ['nullable', 'numeric', 'min:0'],
            'branch_only' => ['nullable', 'boolean'],
        ]);

        $role = Role::findOrFail($data['role_id']);
        if (! Tenant::currentId() && $role->code !== 'super_admin') {
            // Staff without an institution would not be limited to any tenant's data.
            return back()->withErrors(['role_id' => 'Choose an institution to work in before adding its staff.'])->withInput();
        }

        app(SubscriptionService::class)->ensureCapacity(Tenant::institution(), 'users_limit');

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'] ?? $this->freeUsername($data['email']),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'account_type' => $this->accountType($role),
            'branch_id' => $data['branch_id'] ?? null,
            'institution_id' => $role->code === 'super_admin' ? null : Tenant::currentId(),
            'is_active' => $request->boolean('is_active', true),
            'approval_limit' => $data['approval_limit'] ?? null,
            'branch_only' => $request->boolean('branch_only'),
        ]);

        $user->roles()->attach($role->id);

        return redirect()->route('users.index')->with('success', 'User '.$user->name.' created successfully.');
    }

    public function edit(User $user)
    {
        $this->ensureSameTenant($user);

        $roles = $this->assignableRoles()->orderBy('name')->get();
        $branches = Tenant::currentId() ? Branch::where('is_active', true)->get() : collect();
        $currentRoles = $user->roles->pluck('id')->toArray();

        return view('users.create', ['user' => $user, 'roles' => $roles, 'branches' => $branches, 'editing' => true, 'currentRoles' => $currentRoles]);
    }

    public function update(Request $request, User $user)
    {
        $this->ensureSameTenant($user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:50', "unique:users,username,{$user->id}"],
            'email' => ['required', 'email', "unique:users,email,{$user->id}"],
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', 'required_if_accepted:branch_only', Tenant::exists('branches')],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
            'approval_limit' => ['nullable', 'numeric', 'min:0'],
            'branch_only' => ['nullable', 'boolean'],
        ]);

        $role = Role::findOrFail($data['role_id']);
        if (! $user->institution_id && $role->code !== 'super_admin') {
            return back()->withErrors(['role_id' => 'This user does not belong to an institution.'])->withInput();
        }

        $updateData = [
            'name' => $data['name'],
            'username' => $data['username'] ?? $user->username,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'account_type' => $this->accountType($role),
            'branch_id' => $data['branch_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'approval_limit' => $data['approval_limit'] ?? null,
            'branch_only' => $request->boolean('branch_only'),
        ];

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $user->update($updateData);
        $user->roles()->sync([$data['role_id']]);

        return redirect()->route('users.index')->with('success', 'User '.$user->name.' updated successfully.');
    }

    public function destroy(User $user, RecordKeeper $keeper): RedirectResponse
    {
        $this->ensureSameTenant($user);
        $keeper->delete('user', $user);

        return redirect()->route('users.index')->with('success', 'User deleted.');
    }

    /** For staff who lost the phone that made their codes. They can turn it on again. */
    public function resetTwoFactor(User $user, TwoFactor $twoFactor)
    {
        $this->ensureSameTenant($user);
        abort_if($user->isSuperAdmin() && ! Auth::user()->isSuperAdmin(), 404);
        $twoFactor->turnOff($user);
        AuditLog::record('UPDATE', $user, $user->username, 'Two-step sign-in reset for '.$user->name);

        return back()->with('success', $user->name.' can now sign in with the password only.');
    }

    /** Staff sign in with their email, so a username is only a label and can be made from it. */
    private function freeUsername(string $email): string
    {
        $base = Str::limit(Str::lower(Str::before($email, '@')), 40, '');
        $username = $base;
        for ($number = 2; User::where('username', $username)->exists(); $number++) {
            $username = $base.$number;
        }

        return $username;
    }

    /** Answer 404 so an institution cannot learn which user ids exist elsewhere. */
    private function ensureSameTenant(User $user): void
    {
        $tenantId = Tenant::currentId();

        abort_if($user->institution_id !== $tenantId, 404);
        // Changing somebody's password or role would be a way to borrow what they may do.
        abort_unless(Abilities::covers(Auth::user(), $user), 403, 'This colleague may do more than you, so only a director can change them.');
    }

    /** Only the platform owner may hand out the platform owner role. */
    private function assignableRoles(): Builder
    {
        return Role::query()
            ->where('is_active', true)
            ->visibleTo(Tenant::currentId())
            ->when(Tenant::institution(), fn (Builder $query, Institution $institution) => $query->whereNotIn('code', Abilities::hiddenRoles($institution)))
            ->where('code', Auth::user()->isSuperAdmin() ? '=' : '!=', 'super_admin')
            // Nobody makes a colleague who may do more than they may.
            ->whereIn('id', Role::visibleTo(Tenant::currentId())->with('permissions')->get()->filter(fn (Role $role) => Abilities::covers(Auth::user(), $role))->modelKeys());
    }

    private function accountType(Role $role): string
    {
        // The name of an own role is free text and must never mean anything here.
        return $role->institution_id ? 'Staff' : ($role->code === 'super_admin' ? 'Super' : $role->name);
    }
}
