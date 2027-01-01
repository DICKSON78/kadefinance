<?php

namespace App\Services;

use App\Models\BotSupervision;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Role;
use App\Models\User;
use App\Support\AppRegistry;
use App\Support\AppSetup;
use App\Support\Locations;
use App\Support\VicobaRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Opens an institution with its first branch, its director and a trial, as when somebody registers on the web. */
class NewInstitution
{
    /**
     * @param  array<string, mixed>  $data  Checked already; see RegisterController and InstitutionController.
     * @return array<string, mixed>
     */
    public function open(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $tierRequiresBotDetails = InstitutionType::where('name', $data['institution_type'])->value('requires_bot_details') ?? true;
            $complete = $tierRequiresBotDetails
                && ! empty($data['bot_license_no'])
                && ! empty($data['tin_no']);

            $location = collect(array_keys(Locations::LEVELS))->mapWithKeys(fn (string $level) => [$level.'_id' => $data[$level.'_id'] ?? null])->all();

            $institution = Institution::create([
                'name' => $data['institution_name'],
                'code' => $this->uniqueCode($data['institution_name']),
                'phone' => $data['institution_phone'] ?? null,
                'email' => $data['institution_email'] ?? null,
                'address' => $data['institution_address'] ?? null,
                ...$location,
                'mfi_tier' => $data['institution_type'],
                'tin_no' => $data['tin_no'] ?? null,
                'bot_license_no' => $data['bot_license_no'] ?? null,
                'bot_supervision' => $data['bot_supervision'] ?? null,
                'bot_registration_date' => $data['bot_registration_date'] ?? null,
                'onboarding_complete' => $complete,
                'is_active' => true,
            ]);

            AppSetup::run($institution);

            // Only the main office. Other branches are added after signing in, where the plan's limit applies.
            $branch = Branch::create([
                'name' => ($data['branch_name'] ?? null) ?: 'Head Office',
                'code' => $this->branchCode(($data['branch_name'] ?? null) ?: 'Head Office', $institution->id),
                'address' => $data['branch_address'] ?? $data['institution_address'] ?? null,
                'phone' => $data['branch_phone'] ?? $data['institution_phone'] ?? null,
                'email' => $data['branch_email'] ?? $data['institution_email'] ?? null,
                'institution_id' => $institution->id,
                ...$location,
                'is_active' => true,
            ]);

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

            app(SubscriptionService::class)->startTrial($institution);

            // An app stays on unless it was left out, so only those need a note.
            // An app that is not for this kind of institution never shows, so nothing is switched off for it.
            $offered = array_keys(array_filter(self::optionalApps(), fn (array $app) => AppRegistry::suits($app, $institution)));
            foreach (isset($data['apps']) ? array_diff($offered, $data['apps']) : [] as $app) {
                $institution->toggleApp($app, false);
            }

            // A village savings group is one group, so it is there from the start with the usual rules.
            $group = $institution->mfi_tier === InstitutionType::VICOBA && $institution->fresh()->appInstalled('vicoba')
                ? VicobaRules::newGroup($institution->id, $institution->name, [], ['branch_id' => $branch->id]) : null;

            return compact('user', 'institution', 'group');
        });
    }

    /** @return array<string, array<string, mixed>> Apps an institution may do without; the core ones are always on. */
    public static function optionalApps(): array
    {
        return array_filter(AppRegistry::forInstitutions(), fn (string $key) => ! AppRegistry::isCore($key), ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, mixed> What the form of the five steps (auth/_registration) offers. */
    public static function choices(): array
    {
        return [
            'institutionTypes' => InstitutionType::active()->orderBy('sort_order')->get(),
            'botSupervisions' => BotSupervision::active()->orderBy('sort_order')->get(),
            'optionalApps' => self::optionalApps(),
        ];
    }

    /** @return array<string, mixed> The same whether somebody registers alone or the platform opens it for them. */
    public static function rules(Request $request): array
    {
        return [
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
            'apps.*' => ['nullable', Rule::in(array_keys(self::optionalApps()))],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:30', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    private function uniqueCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
        $base = substr($base, 0, 3);
        if (strlen($base) < 2) {
            $base = 'MFI';
        }

        $code = $base;
        $i = 1;
        while (Institution::where('code', $code)->exists()) {
            $code = $base.$i++;
        }

        return $code;
    }

    private function branchCode(string $name, int $institutionId): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name));
        $base = substr($base, 0, 3) ?: 'BR';

        $code = $base;
        $i = 1;
        while (Branch::where('institution_id', $institutionId)->where('code', $code)->exists()) {
            $code = $base.$i++;
        }

        return $code;
    }
}
