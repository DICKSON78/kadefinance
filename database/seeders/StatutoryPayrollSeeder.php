<?php

namespace Database\Seeders;

use App\Models\Coa;
use App\Models\Institution;
use App\Models\PayeBand;
use App\Models\PayrollPayhead;
use Illuminate\Database\Seeder;

class StatutoryPayrollSeeder extends Seeder
{
    /**
     * Create statutory payheads (PAYE, NSSF, SDL, WCF) and PAYE bands for
     * every institution. Idempotent — each tenant only needs running once
     * (also invoked on tenant onboarding).
     */
    public function run(): void
    {
        $institutions = Institution::where('is_active', true)->get();

        foreach ($institutions as $institution) {
            $taxCoa    = Coa::where('code', '2500')->value('id');
            $payableCoa = Coa::where('code', '2300')->value('id');
            $coas = ['tax' => $taxCoa, 'payable' => $payableCoa];

            $this->payhead($institution, 'BASIC',  'Basic Salary',            'Earning',    'Basic',           false, null, null, 0, null);
            $this->payhead($institution, 'PAYE',   'PAYE – Income Tax',       'Deduction',  'stat-paye',       false, null, null, 0, $coas['tax']);
            $this->payhead($institution, 'NSSFE',  'NSSF Employee (10%)',     'Deduction',  'stat-nssf-emp',   true,  null, 10,   0, $coas['payable']);
            $this->payhead($institution, 'NSSFER', 'NSSF Employer (10%)',     'Deduction',  'stat-emp-nssf',   true,  null, 10,   0, $coas['payable']);
            $this->payhead($institution, 'SDL',    'SDL Employer (4%)',       'Deduction',  'stat-emp-sdl',    true,  null, 4,    0, $coas['payable']);
            $this->payhead($institution, 'WCF',    'WCF Employer (1%)',       'Deduction',  'stat-emp-wcf',    true,  null, 1,    0, $coas['payable']);

            $bands = [
                [0, 270000, 0.0,  'First TZS 270,000 taxable - nil'],
                [270000, 520000, 9.0,  '270,001 - 520,000 at 9%'],
                [520000, 1010000, 20.0, '520,001 - 1,010,000 at 20%'],
                [1010000, null, 25.0, 'Over 1,010,000 at 25%'],
            ];

            foreach ($bands as [$from, $to, $rate, $desc]) {
                PayeBand::firstOrCreate(
                    ['institution_id' => $institution->id, 'band_from' => $from, 'band_to' => $to],
                    ['rate_pct' => $rate, 'description' => $desc]
                );
            }
        }
    }

    protected function payhead(
        Institution $institution,
        string $code,
        string $name,
        string $type,
        string $category,
        bool $isPercentage,
        ?int $percentageOf,
        ?float $percentageValue,
        float $defaultAmount,
        ?int $coaId
    ): void {
        PayrollPayhead::firstOrCreate(
            ['code' => $code, 'institution_id' => $institution->id],
            [
                'name'             => $name,
                'type'             => $type,
                'category'         => $category,
                'is_percentage'    => $isPercentage,
                'percentage_of'    => $percentageOf,
                'percentage_value' => $percentageValue ?? 0,
                'default_amount'   => $defaultAmount,
                'coa_id'           => $coaId,
                'status'           => 'Active',
                'institution_id'   => $institution->id,
                'created_by'       => null,
            ]
        );
    }
}