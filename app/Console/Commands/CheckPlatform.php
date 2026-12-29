<?php

namespace App\Console\Commands;

use App\Models\NightlyRun;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

/** What still stands between this server and real customers. Reads only; changes nothing. */
class CheckPlatform extends Command
{
    protected $signature = 'fedhadesk:check';

    protected $description = 'List what must be fixed on this server before real customers use it';

    public function handle(): int
    {
        $failed = 0;
        foreach ($this->checks() as $what => [$ok, $fix]) {
            $this->components->twoColumnDetail($what, $ok ? '<fg=green>OK</>' : '<fg=red>FIX</>');
            if (! $ok) {
                $failed++;
                $this->line("    {$fix}");
            }
        }
        $this->newLine();
        $failed ? $this->components->warn("{$failed} to fix before real customers use this server.") : $this->components->info('This server is ready.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, array{0: bool, 1: string}> */
    private function checks(): array
    {
        $owners = User::whereHas('roles', fn ($roles) => $roles->where('code', 'super_admin'))->get();
        $samples = User::where('email', 'like', '%@kadefinance.co.tz')->where('is_active', true)->get();

        return [
            'Production mode' => [app()->isProduction() && ! config('app.debug'), 'Set APP_ENV=production and APP_DEBUG=false.'],
            'Https address' => [Str::startsWith(config('app.url'), 'https://'), 'Set APP_URL to the https address of the site.'],
            'Cookies only over https' => [(bool) config('session.secure'), 'Set SESSION_SECURE_COOKIE=true.'],
            'Database is up to date' => [$this->migrated(), 'Take a backup, then run: php artisan migrate --force'],
            'Platform owner' => [$owners->isNotEmpty(), 'Run: php artisan fedhadesk:install'],
            'Owner uses two-step sign-in' => [$owners->isNotEmpty() && $owners->every->usesTwoFactor(), 'Sign in as the owner and turn it on under My Profile.'],
            'No sample logins' => [! $samples->contains(fn (User $user) => Hash::check('password', $user->password)), 'This database holds sample accounts with the password "password". Use a clean database.'],
            'Email is sent' => [! in_array(config('mail.default'), ['log', 'array'], true), 'Set MAIL_MAILER=smtp with the details of your mail account.'],
            'Someone is told of faults' => [filled(config('saas.alerts_to')), 'Set ALERTS_TO to the email that should hear of faults and missing backups.'],
            'Database can be dumped' => [config('database.default') === 'sqlite' || $this->canDump(), 'Install mysqldump (package mysql-client or mariadb-client).'],
            'Backups leave this server' => [! Str::startsWith((string) config('filesystems.disks.backup.root'), base_path()), 'Set BACKUP_PATH to another drive or a mounted share.'],
            'Backups are locked' => [filled(config('backup.backup.password')), 'Set BACKUP_ARCHIVE_PASSWORD, and keep a copy of it and of APP_KEY away from this server.'],
            'A backup from the last day' => [$this->hasFreshBackup(), 'Run php artisan backup:run once, and add this cron line: * * * * * cd '.base_path().' && php artisan schedule:run'],
            'Nightly work ran without a fault' => [NightlyRun::where('created_at', '>=', now()->subDay())->exists() && NightlyRun::where('created_at', '>=', now()->subDay())->where('failed', '>', 0)->doesntExist(), 'Run php artisan portfolio:maintenance and read what it says. The cron line above runs it every night.'],
            'Uploads can be written' => [is_writable(storage_path('app/private')) && is_writable(storage_path('logs')), 'Give the web server write access to the storage folder.'],
        ];
    }

    private function migrated(): bool
    {
        $files = array_map(fn (string $file) => basename($file, '.php'), glob(database_path('migrations/*.php')));

        return array_diff($files, DB::table('migrations')->pluck('migration')->all()) === [];
    }

    private function canDump(): bool
    {
        $finder = new ExecutableFinder;

        return $finder->find('mysqldump') !== null || $finder->find('mariadb-dump') !== null;
    }

    private function hasFreshBackup(): bool
    {
        $disk = Storage::disk('backup');
        $newest = collect($disk->files(config('backup.backup.name')))->map(fn (string $file) => $disk->lastModified($file))->max();

        return $newest !== null && $newest >= now()->subDay()->timestamp;
    }
}
