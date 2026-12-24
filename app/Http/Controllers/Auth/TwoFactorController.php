<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A user's own two-step sign-in, from their profile page. */
class TwoFactorController extends Controller
{
    public function start(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        if ($request->user()->usesTwoFactor()) {
            throw ValidationException::withMessages(['code' => 'Two-step sign-in is already on.']);
        }
        $this->checkPassword($request);
        $twoFactor->start($request->user());

        return redirect()->route('users.profile')->withFragment('two-step');
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user();

        if ($user->usesTwoFactor() || ! $codes = $twoFactor->confirm($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the key and the time on your phone, then type the newest code.']);
        }
        AuditLog::record('UPDATE', $user, $user->username, 'Two-step sign-in turned on');

        return redirect()->route('users.profile')->withFragment('two-step')->with('recovery_codes', $codes);
    }

    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $this->checkPassword($request);
        $twoFactor->turnOff($request->user());
        AuditLog::record('UPDATE', $request->user(), $request->user()->username, 'Two-step sign-in turned off');

        return redirect()->route('users.profile')->with('success', 'Two-step sign-in is off.');
    }

    private function checkPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'That is not your password.']);
    }
}
