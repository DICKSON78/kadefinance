<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\Auth\WelcomeEmail;
use App\Models\BotSupervision;
use App\Models\InstitutionType;
use App\Services\Alerts;
use App\Services\NewInstitution;
use App\Support\Locations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.register', [
            'institutionTypes' => InstitutionType::active()->orderBy('sort_order')->get(),
            'botSupervisions' => BotSupervision::active()->orderBy('sort_order')->get(),
            'optionalApps' => NewInstitution::optionalApps(),
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'institution_name' => ['required', 'string', 'max:255'],
            'institution_type' => ['required', 'string', Rule::exists('institution_types', 'name')->where('is_active', true)],
            'institution_phone' => ['nullable', 'string', 'max:40'],
            'institution_email' => ['nullable', 'email', 'max:255'],
            ...Locations::rules($request, required: ['region', 'district']),
            'institution_address' => ['nullable', 'string', 'max:255'],
            'tin_no' => ['nullable', 'string', 'max:30'],
            'bot_license_no' => ['nullable', 'string', 'max:40'],
            'bot_supervision' => ['nullable', 'exists:bot_supervisions,name'],
            'bot_registration_date' => ['nullable', 'date'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'branch_address' => ['nullable', 'string', 'max:255'],
            'branch_phone' => ['nullable', 'string', 'max:40'],
            'branch_email' => ['nullable', 'email', 'max:255'],
            'apps' => ['nullable', 'array'],
            'apps.*' => ['nullable', Rule::in(array_keys(NewInstitution::optionalApps()))],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:30', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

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
