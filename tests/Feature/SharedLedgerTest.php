<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\LoanFundAccount;
use App\Models\PayrollEmployee;
use App\Models\PayrollSalary;
use App\Support\AppSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Payroll, VICOBA and the loan fund post to the same ledger as lending. */
class SharedLedgerTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = $this->createInstitution();
        AppSetup::run($this->institution);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function salary(float $basic): PayrollSalary
    {
        $this->post(route('hr.staff.store'), ['emp_no' => 'E-1', 'first_name' => 'Neema', 'last_name' => 'Kileo', 'basic_salary' => $basic])
            ->assertSessionHasNoErrors();
        $this->post(route('payroll.process'), ['payroll_month' => now()->format('Y-m')])->assertSessionHasNoErrors();

        return PayrollSalary::latest('id')->first();
    }

    /** @return array{Group, int} */
    private function vicoba(): array
    {
        $group = Group::create([
            'name' => 'Umoja', 'code' => 'VG-1', 'institution_id' => $this->institution->id, 'is_vicoba' => true, 'is_active' => true,
            'loan_fund' => 6000, 'social_fund' => 500, 'vicoba_config' => ['share_value' => 1000, 'cycle_months' => 12, 'interest_rate' => 10],
            'cycle_number' => 1, 'cycle_status' => 'Active', 'cycle_started_at' => today(),
        ]);
        $group->members()->attach($this->createClient($this->institution)->id, [
            'role' => 'Member', 'member_no' => 'M-1', 'share_capital' => 6000, 'social_fund' => 500,
            'joined_at' => today(), 'institution_id' => $this->institution->id,
        ]);

        return [$group, (int) $group->members()->withPivot('id')->first()->pivot->id];
    }

    private function meeting(Group $group, int $member, array $amounts): void
    {
        $this->post(route('vicoba.meeting.store', $group), [
            'meeting_date' => today()->toDateString(),
            'items' => [$member => $amounts + ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 0]],
        ])->assertSessionHasNoErrors();
    }

    public function test_salary_posts_tax_contributions_and_net_pay(): void
    {
        $salary = $this->salary(1000000);

        // Tax on 900,000 after NSSF: 20,000 + 48,000 + 35,000.
        $this->assertEquals(797000, $salary->net_pay);

        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasNoErrors();
        $this->assertJournal(['5100' => 1105000, '2500' => -103000, '2300' => -205000, '2350' => -797000], 'payroll_salary', $salary->id);

        $this->post(route('payroll.salary.paid', $salary), ['payment_mode' => 'Mobile Money'])->assertSessionHasNoErrors();
        $this->assertJournal(['2350' => 797000, '1400' => -797000], 'payroll_payment', $salary->id);
    }

    public function test_salary_below_the_tax_threshold_pays_no_income_tax(): void
    {
        $this->assertEquals(270000, $this->salary(300000)->net_pay);
    }

    public function test_skills_levy_applies_from_ten_employees(): void
    {
        foreach (range(1, 9) as $number) {
            PayrollEmployee::create(['emp_no' => "X-{$number}", 'first_name' => 'Staff', 'status' => 'Active', 'institution_id' => $this->institution->id]);
        }

        $this->salary(1000000);
        $salary = PayrollSalary::whereRelation('employee', 'emp_no', 'E-1')->sole();

        $this->assertEquals(35000, $salary->breakdowns()->where('payhead_name', 'like', 'SDL%')->sum('amount'));
    }

    public function test_vicoba_meeting_and_repayment_stay_out_of_the_lenders_own_accounts(): void
    {
        [$group, $member] = $this->vicoba();

        $this->meeting($group, $member, ['shares' => 1, 'social_fund' => 1000, 'loan_disbursed' => 5000]);
        $this->assertJournal(['1521' => -3000, '1520' => 5000, '2710' => -1000, '2700' => -1000], 'vicoba_meeting');

        JournalEntry::query()->update(['reference_type' => 'first_meeting']);
        $this->travel(1)->days();
        $this->meeting($group->fresh(), $member, ['loan_repayment' => 5500]);
        $this->assertJournal(['1521' => 5500, '1520' => -5000, '2720' => -500], 'vicoba_meeting');
    }

    public function test_vicoba_share_out_returns_shares_and_surplus(): void
    {
        [$group] = $this->vicoba();
        $group->update(['loan_fund' => 6800]);

        $this->post(route('vicoba.shareout.execute', $group), ['early' => 1])->assertSessionHasNoErrors();

        $this->assertJournal(['2710' => 6000, '2720' => 800, '1521' => -6800], 'vicoba_shareout');
        $this->assertEquals(0, $group->fresh()->loan_fund);
    }

    /** @return array<string, array{string, ?string}> */
    public static function fundSources(): array
    {
        return [
            'own cash' => ['internal', null],
            'share capital' => ['share_capital', '3000'],
            'bank loan' => ['bank', '2600'],
            'donor' => ['donor', '3300'],
        ];
    }

    #[DataProvider('fundSources')]
    public function test_loan_fund_deposit_is_booked_by_source(string $source, ?string $account): void
    {
        $fund = LoanFundAccount::create(['account_no' => 'LF-1', 'name' => 'Main', 'balance' => 0, 'source' => $source, 'status' => 'Active', 'institution_id' => $this->institution->id]);

        $this->post(route('accounting.loan_fund.deposit'), ['account_id' => $fund->id, 'amount' => 500000, 'source' => $source])->assertSessionHasNoErrors();

        $this->assertEquals(500000, $fund->fresh()->balance);
        if ($account) {
            $this->assertJournal(['1100' => 500000, $account => -500000], 'loan_fund');
        } else {
            $this->assertSame(0, JournalEntry::where('reference_type', 'loan_fund')->count());
        }
    }

    public function test_upgrade_corrects_seeded_rates_ends_open_plans_and_moves_vicoba_balances(): void
    {
        $migration = require database_path('migrations/2026_12_24_180000_add_subscription_billing_and_app_setup.php');
        $migration->down();

        DB::table('payroll_payheads')->where('code', 'SDL')->update(['percentage_value' => 4]);
        DB::table('payroll_payheads')->where('code', 'WCF')->update(['percentage_value' => 2]);
        DB::table('paye_bands')->delete();
        foreach ([[0, 270000, 0], [270000, 520000, 9], [520000, 1010000, 20], [1010000, null, 25]] as [$from, $to, $rate]) {
            DB::table('paye_bands')->insert(['institution_id' => $this->institution->id, 'band_from' => $from, 'band_to' => $to, 'rate_pct' => $rate]);
        }
        $plan = DB::table('plans')->insertGetId(['code' => 'OLD', 'name' => 'Old', 'monthly_price' => 1000, 'features' => '[]', 'is_active' => true]);
        DB::table('subscriptions')->insert(['institution_id' => $this->institution->id, 'plan_id' => $plan, 'start_date' => today()->subDays(3), 'status' => 'Active', 'price_per_month' => 1000]);

        $accounts = DB::table('coas')->where('institution_id', $this->institution->id)->pluck('id', 'code');
        $entry = JournalEntry::create(['journal_no' => 'JE-OLD', 'entry_date' => today(), 'description' => 'Old meeting', 'reference_type' => 'vicoba_meeting', 'reference_id' => 1, 'status' => 'Posted', 'institution_id' => $this->institution->id]);
        $entry->lines()->createMany([['coa_id' => $accounts['1500'], 'debit' => 4000, 'credit' => 0], ['coa_id' => $accounts['3000'], 'debit' => 0, 'credit' => 4000]]);

        $migration->up();

        $this->assertEquals(3.5, DB::table('payroll_payheads')->where('code', 'SDL')->value('percentage_value'));
        $this->assertEquals(2, DB::table('payroll_payheads')->where('code', 'WCF')->value('percentage_value'));
        $this->assertSame([0, 8, 20, 25, 30], DB::table('paye_bands')->orderBy('band_from')->pluck('rate_pct')->map(fn ($rate) => (int) $rate)->all());
        $this->assertStringStartsWith(today()->subDays(3)->addMonthNoOverflow()->toDateString(), DB::table('subscriptions')->value('end_date'));
        $this->assertJournal(['1500' => -4000, '1520' => 4000, '3000' => 4000, '2710' => -4000], 'vicoba_reclassification');
    }
}
