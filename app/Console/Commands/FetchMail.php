<?php

namespace App\Console\Commands;

use App\Services\Mail\Inbox;
use Illuminate\Console\Command;

class FetchMail extends Command
{
    protected $signature = 'mail:fetch';

    protected $description = 'Bring in the new mail of every institution that connected its mail server';

    public function handle(Inbox $inbox): int
    {
        $this->info($inbox->fetchAll().' new messages.');

        return self::SUCCESS;
    }
}
