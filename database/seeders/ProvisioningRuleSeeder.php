<?php

namespace Database\Seeders;

use App\Models\Institution;
use App\Models\ProvisioningRule;
use App\Support\Provisioning;
use Illuminate\Database\Seeder;

/**
 * Seeds Bank of Tanzania-compliant loan classification & provisioning rules
 * per institution, based on each institution's mfi tier:
 *  - Tier 1 / 2: Current 1%, Especially Mentioned 5%, Substandard 25%, Doubtful 50%, Loss 100%
 *  - Tier 3 (SACCOS): Current 0%, EM 10%, Substandard 30%, Doubtful 50%, Loss 100%
 *  - VICOBA/Tier 4: simplified schedule aligned to Tier 2 bands
 */
class ProvisioningRuleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Institution::all() as $institution) {
            foreach (Provisioning::schedule($institution->mfi_tier) as $band) {
                ProvisioningRule::updateOrCreate(
                    [
                        'institution_id' => $institution->id,
                        'name' => $band['classification'],
                    ],
                    [
                        'min_par_days' => $band['min'],
                        'max_par_days' => $band['max'],
                        'provision_percentage' => round($band['rate'] * 100, 2),
                        'description' => 'BOT ' . $band['classification'] . ' classification band',
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}