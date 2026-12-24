<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class RenewSubscriptions extends Command
{
    protected $signature = 'saas:renew';

    protected $description = 'Issue renewal invoices for paid plans that end soon and mark late invoices overdue';

    public function handle(SubscriptionService $subscriptions): int
    {
        $result = $subscriptions->runDaily();
        $this->info("Renewal invoices issued: {$result['issued']}. Marked overdue: {$result['overdue']}.");

        return self::SUCCESS;
    }
}
