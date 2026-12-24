<?php

namespace Database\Seeders;

use App\Models\Institution;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Seeder;

class SaasSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'code' => 'TRIAL', 'name' => 'Trial Community',
                'monthly_price' => 0, 'annual_discount_pct' => 0,
                'features' => [
                    'clients_limit' => 25, 'branches_limit' => 1, 'users_limit' => 3,
                    'payroll' => true, 'compliance' => true, 'vicoba' => true,
                    'savings' => true, 'reports' => true, 'csv_export' => true,
                    'pdf_reports' => false, 'ai_credit_score' => false, 'billing_saas' => false,
                ],
            ],
            [
                'code' => 'STARTER', 'name' => 'Starter SACCOS',
                'monthly_price' => 25000, 'annual_discount_pct' => 15,
                'features' => [
                    'clients_limit' => 250, 'branches_limit' => 2, 'users_limit' => 6,
                    'payroll' => true, 'compliance' => true, 'vicoba' => true,
                    'savings' => true, 'reports' => true, 'csv_export' => true,
                    'pdf_reports' => false, 'ai_credit_score' => false, 'billing_saas' => false,
                ],
            ],
            [
                'code' => 'GROWTH', 'name' => 'Growth MFI',
                'monthly_price' => 75000, 'annual_discount_pct' => 20,
                'features' => [
                    'clients_limit' => 1500, 'branches_limit' => 10, 'users_limit' => 25,
                    'payroll' => true, 'compliance' => true, 'vicoba' => true,
                    'savings' => true, 'reports' => true, 'csv_export' => true,
                    'pdf_reports' => true, 'ai_credit_score' => true, 'billing_saas' => true,
                ],
            ],
            [
                'code' => 'ENTERPRISE', 'name' => 'Enterprise Bank',
                'monthly_price' => 150000, 'annual_discount_pct' => 25,
                'features' => [
                    'clients_limit' => -1, 'branches_limit' => -1, 'users_limit' => -1,
                    'payroll' => true, 'compliance' => true, 'vicoba' => true,
                    'savings' => true, 'reports' => true, 'csv_export' => true,
                    'pdf_reports' => true, 'ai_credit_score' => true, 'billing_saas' => true,
                ],
            ],
        ];

        $plans = [];
        foreach ($catalog as $def) {
            $plan = Plan::firstOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'monthly_price' => $def['monthly_price'],
                    'annual_discount_pct' => $def['annual_discount_pct'],
                    'features' => $def['features'],
                    'is_active' => true,
                ]
            );
            $plans[$def['code']] = $plan;
        }

        $trial = $plans['TRIAL'];

        foreach (Institution::all() as $institution) {
            $hasActive = Subscription::where('institution_id', $institution->id)
                ->whereIn('status', ['Trial', 'Active'])
                ->exists();

            if (! $hasActive) {
                Subscription::create([
                    'institution_id' => $institution->id,
                    'plan_id' => $trial->id,
                    'start_date' => today(),
                    'trial_ends_at' => today()->addDays(config('saas.trial_days')),
                    'status' => 'Trial',
                    'price_per_month' => 0,
                ]);

                $this->command?->info("Trial subscription created for {$institution->name}.");
            }
        }
    }
}
