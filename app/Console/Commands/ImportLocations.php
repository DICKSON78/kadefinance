<?php

namespace App\Console\Commands;

use App\Models\District;
use App\Models\Region;
use App\Models\Street;
use App\Models\Ward;
use App\Services\LocationImporter;
use Illuminate\Console\Command;

class ImportLocations extends Command
{
    protected $signature = 'locations:import';

    protected $description = 'Load the regions, districts, wards and streets of Tanzania. Safe to run again.';

    public function handle(LocationImporter $importer): int
    {
        $importer->districts();
        $importer->places();

        $this->components->info(sprintf(
            '%s regions, %s districts, %s wards and %s streets, villages and shehia.',
            number_format(Region::count()), number_format(District::where('is_listed', true)->count()), number_format(Ward::count()), number_format(Street::count()),
        ));
        if ($unlisted = District::where('is_listed', false)->count()) {
            $this->components->warn("{$unlisted} old district names are not in the official list. Records keep them, but they are no longer offered.");
        }

        return self::SUCCESS;
    }
}
