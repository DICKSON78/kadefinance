<?php

namespace App\Support;

use App\Models\Coa;
use App\Models\Institution;
use App\Models\PayeBand;
use App\Models\PayrollPayhead;
use App\Models\ProvisioningRule;

/**
 * The records an institution needs before its apps work. Everything here is
 * only added when missing, so it can run again on every install.
 */
class AppSetup
{
    /** Monthly PAYE bands for residents of mainland Tanzania: from, to, rate %. */
    public const PAYE_BANDS = [
        [0, 270000, 0],
        [270000, 520000, 8],
        [520000, 760000, 20],
        [760000, 1000000, 25],
        [1000000, null, 30],
    ];

    /** Skills levy applies from this number of employees. */
    public const SDL_MIN_EMPLOYEES = 10;

    /** code, name, type, category, % of gross pay, account */
    public const PAYHEADS = [
        ['BASIC', 'Basic Salary', 'Earning', 'Basic', null, null],
        ['PAYE', 'PAYE – Income Tax', 'Deduction', 'stat-paye', null, '2500'],
        ['NSSFE', 'NSSF Employee (10%)', 'Deduction', 'stat-nssf-emp', 10, '2300'],
        ['NSSFER', 'NSSF Employer (10%)', 'Deduction', 'stat-emp-nssf', 10, '2300'],
        ['SDL', 'SDL Employer (3.5%)', 'Deduction', 'stat-emp-sdl', 3.5, '2300'],
        ['WCF', 'WCF Employer (0.5%)', 'Deduction', 'stat-emp-wcf', 0.5, '2300'],
    ];

    /** @return list<string> Payheads the payroll itself works with. */
    public static function payheadCodes(): array
    {
        return array_column(self::PAYHEADS, 0);
    }

    public static function run(Institution $institution): void
    {
        ChartOfAccounts::ensureFor($institution->id);
        self::provisioningRules($institution);
        self::payroll($institution);
    }

    /** The ranges of the regulator, for an institution that has none of its own yet. */
    public static function provisioningRules(Institution $institution): void
    {
        if (ProvisioningRule::withoutGlobalScopes()->where('institution_id', $institution->id)->exists()) {
            return;
        }

        foreach (Provisioning::schedule($institution->mfi_tier) as $band) {
            ProvisioningRule::create([
                'name' => $band['classification'],
                'min_par_days' => $band['min'],
                'max_par_days' => $band['max'],
                'provision_percentage' => $band['rate'] * 100,
                'is_active' => true,
                'institution_id' => $institution->id,
            ]);
        }
    }

    private static function payroll(Institution $institution): void
    {
        $accounts = Coa::withoutGlobalScopes()->where('institution_id', $institution->id)->pluck('id', 'code');

        foreach (self::PAYHEADS as [$code, $name, $type, $category, $percent, $account]) {
            PayrollPayhead::withoutGlobalScopes()->firstOrCreate(
                ['code' => $code, 'institution_id' => $institution->id],
                [
                    'name' => $name,
                    'type' => $type,
                    'category' => $category,
                    'is_percentage' => $percent !== null,
                    'percentage_value' => $percent ?? 0,
                    'default_amount' => 0,
                    'coa_id' => $account ? $accounts[$account] : null,
                    'status' => 'Active',
                ]
            );
        }

        if (! PayeBand::withoutGlobalScopes()->where('institution_id', $institution->id)->exists()) {
            self::createPayeBands($institution->id);
        }
    }

    public static function createPayeBands(int $institutionId): void
    {
        foreach (self::PAYE_BANDS as [$from, $to, $rate]) {
            PayeBand::create([
                'institution_id' => $institutionId,
                'band_from' => $from,
                'band_to' => $to,
                'rate_pct' => $rate,
                'description' => $to ? 'TZS '.number_format($from).' – '.number_format($to)." at {$rate}%" : 'Over TZS '.number_format($from)." at {$rate}%",
            ]);
        }
    }
}
