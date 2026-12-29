<?php

namespace App\Console\Commands;

use App\Models\CollectionCase;
use App\Services\CollectionCases;
use Illuminate\Console\Command;
use Throwable;

/** Sends what the reminder rules ask for. In the morning, for the nightly work runs while people sleep. */
class SendLateReminders extends Command
{
    protected $signature = 'collections:remind';

    protected $description = 'Remind late borrowers as the reminder rules say';

    public function handle(CollectionCases $cases): int
    {
        $sent = 0;
        foreach (CollectionCase::withoutGlobalScopes()->whereNull('closed_on')->lazyById(200) as $case) {
            try {
                $sent += $cases->remind($case, today()) ? 1 : 0;
            } catch (Throwable $problem) {
                report($problem);
                $this->warn("Case {$case->id}: {$problem->getMessage()}");
            }
        }
        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
