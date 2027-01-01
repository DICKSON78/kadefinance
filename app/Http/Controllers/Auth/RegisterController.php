<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\Auth\WelcomeEmail;
use App\Services\Alerts;
use App\Services\NewInstitution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register', NewInstitution::choices());
    }

    public function register(Request $request)
    {
        $data = $request->validate(NewInstitution::rules($request));

        $result = app(NewInstitution::class)->open($data);

        app(Alerts::class)->institutionJoined($result['institution']->name);

        Auth::login($user = $result['user']);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        Mail::to($user->email)->send(new WelcomeEmail(
            user: $user,
            institution: $result['institution'],
            subscription: $result['institution']->currentSubscription()->first(),
        ));

        return $result['group']
            ? redirect()->route('vicoba.edit', $result['group'])->with('success', 'Welcome. Check the rules of your group, then add its members.')
            : redirect()->route('home');
    }
}
