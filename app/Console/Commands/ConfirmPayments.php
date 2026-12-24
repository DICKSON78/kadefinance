<?php

namespace App\Console\Commands;

use App\Services\GatewayPayments;
use Illuminate\Console\Command;

class ConfirmPayments extends Command
{
    protected $signature = 'payments:confirm';

    protected $description = 'Ask the gateway about mobile money requests that never got a final answer';

    public function handle(GatewayPayments $payments): int
    {
        $result = $payments->confirmUnfinished();
        $this->info("Requests checked: {$result['checked']}. Recorded as paid: {$result['settled']}.");

        return self::SUCCESS;
    }
}
