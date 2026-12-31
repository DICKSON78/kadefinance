<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\LocationImporter;
use Database\Seeders\BotMsp2Seeder;
use Database\Seeders\RegionsDistrictsSectorsSeeder;
use Database\Seeders\RegistrationOptionSeeder;
use Database\Seeders\SaasSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Everything a live server needs before the first institution registers, and no sample data. */
class InstallPlatform extends Command
{
    protected $signature = 'fedhadesk:install {--name= : Name of the platform owner} {--email= : Email the platform owner signs in with}';

    protected $description = 'Load places, institution types, plans and roles, and make the platform owner. Safe to run again';

    public function handle(): int
    {
        foreach ([RegistrationOptionSeeder::class, RegionsDistrictsSectorsSeeder::class, BotMsp2Seeder::class, SaasSeeder::class] as $seeder) {
            $this->components->task(class_basename($seeder), fn () => $this->callSilently('db:seed', ['--class' => $seeder, '--force' => true]) === self::SUCCESS);
        }

        $this->components->task('Wards and streets', fn () => app(LocationImporter::class)->places());

        foreach (['super_admin' => 'Super Admin', 'director' => 'Director', 'loan_officer' => 'Loan Officer', 'cashier' => 'Cashier', 'accountant' => 'Accountant', 'auditor' => 'Auditor'] as $code => $name) {
            Role::firstOrCreate(['code' => $code], ['name' => $name, 'is_system' => true, 'is_active' => true]);
        }

        if (! $this->makeOwner()) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->call('fedhadesk:check');

        return self::SUCCESS;
    }

    private function makeOwner(): bool
    {
        if (User::whereHas('roles', fn ($roles) => $roles->where('code', 'super_admin'))->exists()) {
            $this->components->info('A platform owner already exists. Nothing was changed there.');

            return true;
        }

        $data = [
            'name' => $this->option('name') ?: $this->ask('Name of the platform owner'),
            'email' => $this->option('email') ?: $this->ask('Email they sign in with'),
        ];
        $check = Validator::make($data, ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'unique:users']]);
        if ($check->fails()) {
            $this->components->error($check->errors()->first());

            return false;
        }

        // Never a known or typed password: it is shown once here and changed after the first sign-in.
        $password = Str::password(16, symbols: false);
        $owner = User::create([
            ...$data,
            'username' => Str::before($data['email'], '@'),
            'password' => $password,
            'account_type' => 'Super',
            'is_active' => true,
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $owner->roles()->attach(Role::where('code', 'super_admin')->value('id'));

        $this->components->info("Platform owner {$data['email']} can sign in with this password, shown only now: {$password}");
        $this->line('  Change it under My Profile and turn on two-step sign-in there.');

        return true;
    }
}
