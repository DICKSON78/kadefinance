<?php

namespace Tests\Concerns;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Insurance\Customer;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Product;
use App\Models\Insurance\Reinsurer;
use App\Models\Insurance\Treaty;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Services\Insurance\Underwriting;
use App\Services\MoneyAccounts;
use App\Support\ChartOfAccounts;

trait CreatesInsuranceData
{
    protected function createInsurer(string $code = 'INS'): Institution
    {
        $institution = Institution::create(['name' => "Insurer {$code}", 'code' => $code, 'mfi_tier' => 'BIMA', 'is_active' => true]);
        ChartOfAccounts::ensureFor($institution->id);
        // Whether the money is there is tested in MoneyTest.
        InstitutionSetting::setValue($institution->id, MoneyAccounts::SETTING, '0');

        return $institution;
    }

    protected function createInsuranceStaff(Institution $institution, string $accountType = 'Director'): User
    {
        $username = strtolower(str_replace(' ', '_', $accountType)).'_'.uniqid();

        return User::create([
            'name' => $accountType, 'username' => $username, 'email' => $username.'@test.example', 'password' => bcrypt('password'),
            'account_type' => $accountType, 'institution_id' => $institution->id, 'is_active' => true,
        ]);
    }

    /** Motor at 4%, VAT 18%, levy 1.5%, stamp 1,000 and a commission of 10%. An underwriter accepts up to 50 million. */
    protected function createInsuranceProduct(Institution $institution, array $attributes = []): Product
    {
        return Product::create([
            'institution_id' => $institution->id, 'code' => 'P-'.uniqid(), 'name' => 'Motor Comprehensive', 'class' => 'Motor', 'rate' => 4, 'min_premium' => 100000,
            'period_months' => 12, 'commission_rate' => 10, 'vat_rate' => 18, 'levy_rate' => 1.5, 'stamp_duty' => 1000,
            'excess_rate' => 10, 'excess_min' => 200000, 'authority_limit' => 50000000, 'ibnr_rate' => 5, 'is_active' => true, ...$attributes,
        ]);
    }

    protected function createInsured(Institution $institution, array $attributes = []): Customer
    {
        return Customer::create([
            'institution_id' => $institution->id, 'customer_no' => 'C-'.uniqid(), 'kind' => 'Individual', 'name' => 'Asha Mrema', 'gender' => 'Female', 'phone' => '0712000000', ...$attributes,
        ]);
    }

    protected function createTreaty(Institution $institution, string $kind, array $attributes = [], ?Reinsurer $reinsurer = null): Treaty
    {
        $reinsurer ??= Reinsurer::create(['institution_id' => $institution->id, 'name' => 'Re '.uniqid()]);
        $treaty = Treaty::create([
            'institution_id' => $institution->id, 'name' => $kind, 'kind' => $kind, 'starts_on' => now()->startOfYear(), 'ends_on' => now()->endOfYear(), ...$attributes,
        ]);
        $treaty->shares()->create(['institution_id' => $institution->id, 'reinsurer_id' => $reinsurer->id, 'share' => 100]);

        return $treaty;
    }

    /** One vehicle for 30 million from today for a year, unless told otherwise. */
    protected function createQuote(Institution $institution, array $attributes = []): Policy
    {
        return app(Underwriting::class)->quote([
            'product_id' => $attributes['product_id'] ?? $this->createInsuranceProduct($institution)->id,
            'customer_id' => $attributes['customer_id'] ?? $this->createInsured($institution)->id,
            'starts_on' => today()->toDateString(), 'months' => 12, 'instalments' => 1,
            'items' => [['description' => 'Toyota Hilux', 'identifier' => 'T 123 ABC', 'sum_insured' => 30000000, 'rate' => 4]],
            ...$attributes,
        ]);
    }

    protected function issuePolicy(Institution $institution, array $attributes = []): Policy
    {
        return app(Underwriting::class)->issue($this->createQuote($institution, $attributes));
    }

    /** Balance of an account, above zero for a debit. */
    protected function accountBalance(Institution $institution, string $code): float
    {
        return round((float) JournalEntryLine::query()
            ->join('coas as coa', 'coa.id', '=', 'journal_entry_lines.coa_id')
            ->where('coa.institution_id', $institution->id)->where('coa.code', $code)
            ->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance'), 2);
    }
}
