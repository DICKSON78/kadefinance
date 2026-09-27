<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\Auth\PasswordResetMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    protected int $expiresMinutes = 60;

    public function showLinkRequestForm()
    {
        return view('auth.forgot');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                ['token' => Hash::make($token), 'created_at' => now()]
            );

            Mail::to($user->email)->send(new PasswordResetMail(
                token: $token,
                email: $user->email,
                name: $user->name,
            ));
        }

        return back()->with('status', 'If that email address exists, we have emailed you a password reset link.');
    }

    public function showResetForm(string $token)
    {
        $email = request('email');
        return view('auth.reset', ['token' => $token, 'email' => $email]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
        ]);

        $row = DB::table('password_reset_tokens')->where('email', $request->email)->first();

        if (! $row || ! Hash::check($request->token, $row->token)) {
            return back()->withErrors(['email' => 'This password reset link is invalid.']);
        }

        if ($row->created_at && \Carbon\Carbon::parse($row->created_at)->lt(now()->subMinutes($this->expiresMinutes))) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            return back()->withErrors(['email' => 'This password reset link has expired. Please request a new one.']);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return back()->withErrors(['email' => 'We could not find an account with that email address.']);
        }

        $user->update(['password' => Hash::make($request->password)]);

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return redirect()->route('login')->with('status', 'Your password has been reset. Please sign in with your new password.');
    }
}