<?php

namespace Database\Seeders;

use App\Models\BotSupervision;
use App\Models\InstitutionType;
use Illuminate\Database\Seeder;

class RegistrationOptionSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'Tier 2', 'code' => 'TIER2', 'requires_bot_details' => true, 'sort_order' => 1],
            ['name' => 'Tier 3', 'code' => 'TIER3', 'requires_bot_details' => true, 'sort_order' => 2],
            ['name' => 'Tier 4', 'code' => 'TIER4', 'requires_bot_details' => true, 'sort_order' => 3, 'is_active' => false],
            ['name' => 'VICOBA', 'code' => 'VICOBA', 'requires_bot_details' => true, 'sort_order' => 4],
            ['name' => 'BIMA', 'code' => 'BIMA', 'requires_bot_details' => true, 'sort_order' => 5],
        ];

        foreach ($types as $type) {
            InstitutionType::updateOrCreate(
                ['name' => $type['name']],
                array_merge(['is_active' => true], $type)
            );
        }

        $supervisions = [
            ['name' => 'Deposit-taking', 'code' => 'DT', 'sort_order' => 1],
            ['name' => 'Non-deposit-taking', 'code' => 'NDT', 'sort_order' => 2],
        ];

        foreach ($supervisions as $sup) {
            BotSupervision::updateOrCreate(
                ['name' => $sup['name']],
                array_merge($sup, ['is_active' => true])
            );
        }
    }
}
