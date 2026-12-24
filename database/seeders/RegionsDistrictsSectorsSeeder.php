<?php

namespace Database\Seeders;

use App\Models\Sector;
use App\Services\LocationImporter;
use Illuminate\Database\Seeder;

class RegionsDistrictsSectorsSeeder extends Seeder
{
    public function run(): void
    {
        app(LocationImporter::class)->districts();

        // ============ SECTORS ============
        $sectors = [
            'Agriculture', 'Livestock', 'Fishing', 'Business', 'Salaried', 'Student', 'Unemployed', 'Farmer', 'Industry', 'Transport', 'Services',
        ];
        foreach ($sectors as $sectorName) {
            Sector::firstOrCreate(['name' => $sectorName], ['code' => strtoupper(substr($sectorName, 0, 4))]);
        }

        $this->command->info('✓ Regions, districts and sectors seeded.');
    }
}
