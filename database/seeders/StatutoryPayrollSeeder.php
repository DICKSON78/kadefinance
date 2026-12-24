<?php

namespace Database\Seeders;

use App\Models\Institution;
use App\Support\AppSetup;
use Illuminate\Database\Seeder;

class StatutoryPayrollSeeder extends Seeder
{
    /** Give every institution the records its apps start with. Safe to run again. */
    public function run(): void
    {
        Institution::where('is_active', true)->get()->each(fn (Institution $institution) => AppSetup::run($institution));
    }
}
