<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! password_verify($credentials['password'], $user->password)) {
            return back()
                ->withErrors(['email' => 'Invalid credentials. Please try again.'])
                ->withInput($request->only('email'));
        }

        if (! $user->is_active) {
            return back()
                ->withErrors(['email' => 'Your account has been disabled. Contact the administrator.'])
                ->withInput($request->only('email'));
        }

        Auth::login($user);
        $request->session()->regenerate();

        $user->update(['last_login_at' => now()]);

        AuditLog::create([
            'user_id' => $user->id,
            'username' => $user->username ?? $user->email,
            'action' => 'LOGIN',
            'entity_type' => 'User',
            'entity_id' => $user->id,
            'summary' => 'User logged in',
            'ip_address' => $request->ip(),
            'user_agent' => substr($request->userAgent(), 0, 500),
            'institution_id' => $user->institution_id,
        ]);

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function profile()
    {
        return view('settings.profile', ['user' => Auth::user()]);
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'old_password' => ['required'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
        ]);

        $user = Auth::user();
        if (! Hash::check($request->old_password, $user->password)) {
            return back()->withErrors(['old_password' => 'The old password is incorrect.']);
        }

        $user->update(['password' => Hash::make($request->new_password)]);

        AuditLog::create([
            'user_id' => $user->id,
            'username' => $user->username ?? $user->email,
            'action' => 'UPDATE',
            'entity_type' => 'User',
            'entity_id' => $user->id,
            'summary' => 'Password changed',
            'institution_id' => $user->institution_id,
        ]);

        return back()->with('success', 'Password changed successfully.');
    }
}