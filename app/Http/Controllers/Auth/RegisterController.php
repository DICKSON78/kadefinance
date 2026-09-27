<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\Auth\WelcomeEmail;
use App\Models\BotSupervision;
use App\Models\Branch;
use App\Models\District;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Plan;
use App\Models\Region;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return view('auth.register', [
            'regions' => Region::with('districts')->orderBy('name')->get(),
            'institutionTypes' => InstitutionType::active()->orderBy('sort_order')->get(),
            'botSupervisions' => BotSupervision::active()->orderBy('sort_order')->get(),
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'institution_name' => ['required', 'string', 'max:255'],
            'institution_type' => ['required', 'string', 'exists:institution_types,name'],
            'institution_phone' => ['nullable', 'string', 'max:40'],
            'institution_email' => ['nullable', 'email', 'max:255'],
            'region_id' => ['nullable', 'exists:regions,id'],
            'district_id' => ['nullable', 'exists:districts,id'],
            'institution_address' => ['nullable', 'string', 'max:255'],
            'tin_no' => ['nullable', 'string', 'max:30'],
            'bot_license_no' => ['nullable', 'string', 'max:40'],
            'bot_supervision' => ['nullable', 'exists:bot_supervisions,name'],
            'bot_registration_date' => ['nullable', 'date'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'branch_address' => ['nullable', 'string', 'max:255'],
            'branch_phone' => ['nullable', 'string', 'max:40'],
            'branch_email' => ['nullable', 'email', 'max:255'],
            'branches' => ['nullable', 'array'],
            'branches.*.name' => ['nullable', 'string', 'max:255'],
            'branches.*.address' => ['nullable', 'string', 'max:255'],
            'branches.*.phone' => ['nullable', 'string', 'max:40'],
            'branches.*.email' => ['nullable', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:30', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/'],
        ]);

        $result = DB::transaction(function () use ($data) {
            $tierRequiresBotDetails = InstitutionType::where('name', $data['institution_type'])->value('requires_bot_details') ?? true;
            $complete = $tierRequiresBotDetails
                && ! empty($data['bot_license_no'])
                && ! empty($data['tin_no']);

            $institution = Institution::create([
                'name' => $data['institution_name'],
                'code' => $this->uniqueCode($data['institution_name']),
                'phone' => $data['institution_phone'] ?? null,
                'email' => $data['institution_email'] ?? null,
                'address' => $data['institution_address'] ?? null,
                'region_id' => $data['region_id'] ?? null,
                'district_id' => $data['district_id'] ?? null,
                'mfi_tier' => $data['institution_type'],
                'tin_no' => $data['tin_no'] ?? null,
                'bot_license_no' => $data['bot_license_no'] ?? null,
                'bot_supervision' => $data['bot_supervision'] ?? null,
                'bot_registration_date' => $data['bot_registration_date'] ?? null,
                'onboarding_complete' => $complete,
                'is_active' => true,
            ]);

            $branch = Branch::create([
                'name' => $data['branch_name'] ?: 'Head Office',
                'code' => $this->branchCode($data['branch_name'] ?: 'Head Office', $institution->id),
                'address' => $data['branch_address'] ?? null,
                'phone' => $data['branch_phone'] ?? null,
                'email' => $data['branch_email'] ?? null,
                'institution_id' => $institution->id,
                'is_active' => true,
            ]);

            foreach (($data['branches'] ?? []) as $branchDef) {
                if (empty($branchDef['name'])) {
                    continue;
                }
                Branch::create([
                    'name' => $branchDef['name'],
                    'code' => $this->branchCode($branchDef['name'], $institution->id),
                    'address' => $branchDef['address'] ?? null,
                    'phone' => $branchDef['phone'] ?? null,
                    'email' => $branchDef['email'] ?? null,
                    'institution_id' => $institution->id,
                    'is_active' => true,
                ]);
            }

            $directorRole = Role::firstOrCreate(
                ['code' => 'director', 'is_system' => true],
                ['name' => 'Director', 'description' => 'Institution director and account owner', 'is_active' => true]
            );

            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'] ?? null,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'account_type' => 'Director',
                'institution_id' => $institution->id,
                'branch_id' => $branch->id,
                'is_active' => true,
            ]);
            $user->roles()->attach($directorRole->id);

            $trialPlan = Plan::firstOrCreate(
                ['code' => 'TRIAL'],
                [
                    'name' => 'Trial Community',
                    'monthly_price' => 0,
                    'annual_discount_pct' => 0,
                    'features' => [
                        'clients_limit' => 25, 'branches_limit' => 1, 'users_limit' => 3,
                        'payroll' => true, 'compliance' => true, 'vicoba' => true,
                        'savings' => true, 'reports' => true, 'csv_export' => true,
                        'pdf_reports' => false, 'ai_credit_score' => false, 'billing_saas' => false,
                    ],
                    'is_active' => true,
                ]
            );

            Subscription::create([
                'institution_id' => $institution->id,
                'plan_id' => $trialPlan->id,
                'start_date' => today(),
                'trial_ends_at' => today()->addDays(5),
                'end_date' => null,
                'status' => 'Trial',
                'price_per_month' => 0,
            ]);

            return compact('user', 'institution');
        });

        Auth::login($user = $result['user']);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        Mail::to($user->email)->send(new WelcomeEmail(
            user: $user,
            institution: $result['institution'],
            subscription: $result['institution']->currentSubscription()->first(),
        ));

        return redirect()->route('dashboard');
    }

    protected function uniqueCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
        $base = substr($base, 0, 3);
        if (strlen($base) < 2) {
            $base = 'MFI';
        }

        $code = $base;
        $i = 1;
        while (Institution::where('code', $code)->exists()) {
            $code = $base . $i++;
        }

        return $code;
    }

    protected function branchCode(string $name, int $institutionId): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
        $base = substr($base, 0, 3) ?: 'BR';

        $code = $base;
        $i = 1;
        while (Branch::where('institution_id', $institutionId)->where('code', $code)->exists()) {
            $code = $base . $i++;
        }

        return $code;
    }
}