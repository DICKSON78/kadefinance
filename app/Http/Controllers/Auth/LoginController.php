<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class LoginController extends Controller
{
    /** Session key of a sign-in that still needs its code. */
    public const WAITING = 'login.waiting';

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

        // An unknown email takes as long as a known one, so the time tells nobody which addresses have an account.
        if (! Hash::check($credentials['password'], $user->password ?? $this->nobodysPassword()) || ! $user) {
            return back()
                ->withErrors(['email' => 'Invalid credentials. Please try again.'])
                ->withInput($request->only('email'));
        }

        if (! $user->is_active) {
            return back()
                ->withErrors(['email' => 'Your account has been disabled. Contact the administrator.'])
                ->withInput($request->only('email'));
        }

        if ($user->usesTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put(self::WAITING, ['id' => $user->id, 'until' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('login.code');
        }

        return $this->signIn($request, $user);
    }

    /** The hash of a password nobody knows, as slow to check as a real one. */
    private function nobodysPassword(): string
    {
        return Cache::remember('login.nobody', now()->addMonth(), fn (): string => Hash::make(Str::random(40)));
    }

    public function showCodeForm(Request $request)
    {
        return $this->waitingUser($request) ? view('auth.code') : redirect()->route('login');
    }

    /** The second step: a code from the phone, or one of the recovery codes. */
    public function code(Request $request, TwoFactor $twoFactor)
    {
        $user = $this->waitingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        if (! $twoFactor->accepts($user, $data['code'])) {
            return back()->withErrors(['code' => 'That code is not right. Wait for the next one and try again.']);
        }
        $request->session()->forget(self::WAITING);

        return $this->signIn($request, $user);
    }

    /** The user whose password was right but who still owes a code. */
    private function waitingUser(Request $request): ?User
    {
        $waiting = $request->session()->get(self::WAITING);

        return $waiting && $waiting['until'] >= now()->timestamp
            ? User::where('is_active', true)->find($waiting['id'])
            : null;
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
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
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'institution_id' => $user->institution_id,
        ]);

        return redirect()->route('home');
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
            'new_password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = Auth::user();
        if (! Hash::check($request->old_password, $user->password)) {
            return back()->withErrors(['old_password' => 'The old password is incorrect.']);
        }

        $user->update(['password' => Hash::make($request->new_password)]);
        $request->session()->regenerate();

        AuditLog::create([
            'user_id' => $user->id,
            'username' => $user->username ?? $user->email,
            'action' => 'UPDATE',
            'entity_type' => 'User',
            'entity_id' => $user->id,
            'summary' => 'Password changed',
            'institution_id' => $user->institution_id,
        ]);

        return back()->with('success', 'Password changed. Any other computer or phone that was signed in as you has been signed out.');
    }
}
