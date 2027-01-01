<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Alerts;
use App\Support\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/** Each person hears in the morning what falls due around this day, by what they may do and the branch they see. */
class SendMorningAlerts extends Command
{
    protected $signature = 'alerts:morning';

    protected $description = 'Tell the staff which bills, taxes, deposits and papers have their day near';

    public function handle(Alerts $alerts): int
    {
        $told = 0;
        $people = User::withoutGlobalScopes()->where('is_active', true)->where(fn ($any) => $any->whereNull('institution_id')->orWhereHas('institution', fn ($institution) => $institution->where('is_active', true)))->with('roles')->get();
        foreach ($people as $user) {
            Auth::setUser($user);
            Tenant::clear();
            try {
                $told += $alerts->morning($user);
            } catch (\Throwable $problem) {
                // One who cannot be told does not hold back the others.
                report($problem);
            }
        }
        Auth::forgetUser();
        Tenant::clear();
        $this->info("Told of {$told} jobs.");

        return self::SUCCESS;
    }
}
