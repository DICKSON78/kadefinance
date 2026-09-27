<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['branch']);

        if (Auth::user()?->institution_id) {
            $query->where('institution_id', Auth::user()->institution_id);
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
        $roles = Role::orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();
        return view('users.create', ['user' => new User, 'roles' => $roles, 'branches' => $branches, 'editing' => false]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'unique:users'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => Hash::make($data['password']),
            'account_type' => Role::findOrFail($data['role_id'])->name,
            'branch_id' => $data['branch_id'] ?? null,
            'institution_id' => Auth::user()->institution_id,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($request->has('role_id')) {
            $user->roles()->attach($data['role_id']);
        }

        return redirect()->route('users.index')->with('success', 'User ' . $user->name . ' created successfully.');
    }

    public function edit(User $user)
    {
        $roles = Role::orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();
        $currentRoles = $user->roles->pluck('id')->toArray();
        return view('users.create', ['user' => $user, 'roles' => $roles, 'branches' => $branches, 'editing' => true, 'currentRoles' => $currentRoles]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', "unique:users,username,{$user->id}"],
            'email' => ['required', 'email', "unique:users,email,{$user->id}"],
            'password' => ['nullable', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        $updateData = [
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'account_type' => Role::findOrFail($data['role_id'])->name,
            'branch_id' => $data['branch_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $user->update($updateData);
        $user->roles()->sync([$data['role_id']]);

        return redirect()->route('users.index')->with('success', 'User ' . $user->name . ' updated successfully.');
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->withErrors(['general' => 'You cannot delete yourself.']);
        }
        $user->roles()->detach();
        $user->delete();
        return redirect()->route('users.index')->with('success', 'User deleted.');
    }
}