<?php

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\BooksRoutine;
use App\Support\Tenant;
use Illuminate\Console\Command;

class RunBooksRoutine extends Command
{
    protected $signature = 'books:routine';

    protected $description = 'Post depreciation, costs paid ahead, tax in fees and recurring entries for every institution';

    public function handle(): int
    {
        foreach (Institution::where('is_active', true)->pluck('id') as $id) {
            $done = array_filter(Tenant::runAs($id, fn () => app(BooksRoutine::class)->run($id)));
            if ($done !== []) {
                $this->info("Institution {$id}: ".json_encode($done));
            }
        }

        return self::SUCCESS;
    }
}
