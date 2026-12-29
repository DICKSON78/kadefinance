<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\LoanProvision;
use App\Models\ProvisioningRule;
use App\Services\CreditLoss;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Provisions by expected credit loss: IFRS 9, and reg. 43 of the Zanzibar regulations of 2025. */
class ExpectedLossTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        foreach ([['Current', 0, 30, 1], ['Late', 31, null, 50]] as [$name, $from, $to, $rate]) {
            ProvisioningRule::create(['institution_id' => $this->institution->id, 'name' => $name, 'min_par_days' => $from, 'max_par_days' => $to, 'provision_percentage' => $rate, 'is_active' => true]);
        }
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function method(array $data = []): TestResponse
    {
        return $this->post(route('accounting.provisions.method'), ['method' => 'ecl', 'pd1' => 1, 'pd2' => 25, 'lgd' => 100, ...$data]);
    }

    private function calculate(string $date): array
    {
        $this->travelTo($date);
        $this->post(route('accounting.provisions.calculate'), ['as_of_date' => $date])->assertSessionHasNoErrors();

        return session('provision_preview');
    }

    /** @return array<string, array{string, int, float}> */
    public static function stages(): array
    {
        return [
            'paying' => ['2026-07-01', 1, 3000], 'still 30 days late' => ['2026-07-31', 1, 3000], '31 days late' => ['2026-08-01', 2, 75000],
            '90 days late' => ['2026-09-29', 2, 75000], 'in default' => ['2026-09-30', 3, 300000],
        ];
    }

    #[DataProvider('stages')]
    public function test_a_loan_moves_through_the_stages_as_it_gets_later(string $date, int $stage, float $amount): void
    {
        $this->createDisbursedLoan($this->institution);
        $this->method()->assertSessionHasNoErrors();

        $row = $this->calculate($date)['provisions'][0];

        $this->assertSame([$stage, $amount], [$row['stage'], (float) $row['provision_amount']]);
    }

    public function test_the_percentages_by_days_late_are_a_floor_when_asked_for(): void
    {
        $this->createDisbursedLoan($this->institution);
        $this->method(['floor' => 1])->assertSessionHasNoErrors();

        $preview = $this->calculate('2026-08-15');

        $this->assertSame([150000.0, true, 75000.0], [(float) $preview['total_provision'], $preview['provisions'][0]['at_minimum'], (float) $preview['ecl']['expected']]);
    }

    public function test_a_change_for_what_is_ahead_needs_a_reason_and_raises_the_loss(): void
    {
        $this->createDisbursedLoan($this->institution);
        $this->method(['adjust' => 20])->assertSessionHasErrors('reason');
        $this->method(['adjust' => 20, 'reason' => 'Drought expected'])->assertSessionHasNoErrors();

        $this->assertSame(3600.0, (float) $this->calculate('2026-07-01')['total_provision']);
        $this->get(route('accounting.provisions'))->assertOk()->assertSee('Drought expected')->assertSee('Stage 1');
    }

    public function test_the_expected_loss_is_posted_and_the_next_one_posts_only_the_change(): void
    {
        $this->createDisbursedLoan($this->institution);
        $this->method();
        $this->calculate('2026-07-01');
        $this->post(route('accounting.provisions.post'))->assertSessionHasNoErrors();
        $this->calculate('2026-08-15');
        $this->post(route('accounting.provisions.post'))->assertSessionHasNoErrors();

        $this->assertSame(-75000.0, $this->accountBalance($this->institution, '1510'));
        $this->assertSame([['ecl', 1], ['ecl', 2]], LoanProvision::orderBy('id')->get()->map(fn ($row) => [$row->method, (int) $row->stage])->all());
    }

    public function test_own_history_takes_over_once_there_is_enough_of_it(): void
    {
        $this->travelTo('2025-07-01');
        $product = $this->createLoanProduct($this->institution, ['code' => 'OLD']);
        foreach (range(1, CreditLoss::ENOUGH_LOANS - 1) as $number) {
            $this->createDisbursedLoan($this->institution, ['product_id' => $product->id]);
        }
        $this->travelTo('2026-07-01');
        Tenant::set($this->institution->id);
        $history = fn (): array => app(CreditLoss::class)->history(CarbonImmutable::today());
        $this->assertNull($history()['pd1']);

        $this->travelTo('2025-07-01');
        $this->createDisbursedLoan($this->institution, ['product_id' => $product->id]);
        $this->travelTo('2026-07-01');

        // All thirty stopped paying within the year and nothing came back.
        $found = $history();
        $this->assertSame([CreditLoss::ENOUGH_LOANS, 100.0], [$found['loans1'], $found['lgd']]);
        $this->assertGreaterThan(90, $found['pd1']);
    }

    public function test_days_late_stays_the_way_until_somebody_changes_it(): void
    {
        $this->createDisbursedLoan($this->institution);

        $this->assertArrayNotHasKey('ecl', $this->calculate('2026-08-15'));
        $this->assertSame(150000.0, (float) session('provision_preview')['total_provision']);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        $this->method()->assertForbidden();
    }
}
