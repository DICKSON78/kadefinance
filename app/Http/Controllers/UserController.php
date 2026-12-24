<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['branch']);

        if ($tenantId = Tenant::currentId()) {
            $query->where('institution_id', $tenantId);
        }

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('username', 'like', "%{$request->search}%")
                ->orWhere('name', 'like', "%{$request->search}%")
                ->orWhere('email', 'like', "%{$request->search}%"));
        }

        $users = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        $roles = $this->assignableRoles()->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();

        return view('users.create', ['user' => new User, 'roles' => $roles, 'branches' => $branches, 'editing' => false]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:50', 'unique:users'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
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
        ]);

        $user->roles()->attach($role->id);

        return redirect()->route('users.index')->with('success', 'User '.$user->name.' created successfully.');
    }

    public function edit(User $user)
    {
        $this->ensureSameTenant($user);

        $roles = $this->assignableRoles()->orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();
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
            'password' => ['nullable', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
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
        ];

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $user->update($updateData);
        $user->roles()->sync([$data['role_id']]);

        return redirect()->route('users.index')->with('success', 'User '.$user->name.' updated successfully.');
    }

    public function destroy(User $user)
    {
        $this->ensureSameTenant($user);

        if ($user->id === Auth::id()) {
            return back()->withErrors(['general' => 'You cannot delete yourself.']);
        }
        $user->roles()->detach();
        $user->delete();

        return redirect()->route('users.index')->with('success', 'User deleted.');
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

        abort_if($tenantId && $user->institution_id !== $tenantId, 404);
    }

    /** Only the platform owner may hand out the platform owner role. */
    private function assignableRoles(): Builder
    {
        return Role::query()
            ->where('is_active', true)
            ->when(! Auth::user()->isSuperAdmin(), fn (Builder $query) => $query->where('code', '!=', 'super_admin'));
    }

    private function accountType(Role $role): string
    {
        return $role->code === 'super_admin' ? 'Super' : $role->name;
    }
}
