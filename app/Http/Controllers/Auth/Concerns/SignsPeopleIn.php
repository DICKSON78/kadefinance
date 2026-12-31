<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Http\Controllers\Auth\LoginController;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** What follows once somebody has shown who they are, by password or by a work account. */
trait SignsPeopleIn
{
    /** The code from the phone is asked for either way. */
    protected function admit(Request $request, User $user): RedirectResponse
    {
        if (! $user->is_active) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Your account has been disabled. Contact the administrator.'])
                ->withInput($request->only('email'));
        }

        if ($user->usesTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put(LoginController::WAITING, ['id' => $user->id, 'until' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('login.code');
        }

        return $this->signIn($request, $user);
    }

    protected function signIn(Request $request, User $user): RedirectResponse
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
}
