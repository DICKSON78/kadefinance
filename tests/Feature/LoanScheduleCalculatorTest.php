<?php

namespace Tests\Feature;

use App\Services\LoanScheduleCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoanScheduleCalculatorTest extends TestCase
{
    private const TERMS = [
        'interest_rate' => 2, 'rate_frequency' => 'monthly', 'interest_method' => 'declining_balance',
        'amortization_type' => 'equal_installments', 'tenor' => 12, 'tenor_unit' => 'months',
    ];

    private function rows(float $amount, array $terms = []): array
    {
        return (new LoanScheduleCalculator)->rows($amount, [...self::TERMS, ...$terms]);
    }

    public function test_equal_installments_follow_the_annuity_formula(): void
    {
        // 1,000,000 x 0.02 / (1 - 1.02^-12) = 94,559.60
        $rows = $this->rows(1000000);

        $this->assertSame([94560.0], array_values(array_unique(array_column(array_slice($rows, 0, 11), 'total'))));
        $this->assertSame([20000.0, 74560.0], [$rows[0]['interest'], $rows[0]['principal']]);
        $this->assertEqualsWithDelta(94560, $rows[11]['total'], 12);
    }

    public function test_equal_principal_charges_interest_on_the_falling_balance(): void
    {
        $rows = $this->rows(300000, ['tenor' => 3, 'interest_rate' => 10, 'amortization_type' => 'equal_principal']);

        $this->assertSame([100000.0, 100000.0, 100000.0], array_column($rows, 'principal'));
        $this->assertSame([30000.0, 20000.0, 10000.0], array_column($rows, 'interest'));
    }

    public function test_flat_interest_stays_on_the_original_amount(): void
    {
        $rows = $this->rows(300000, ['tenor' => 3, 'interest_rate' => 10, 'interest_method' => 'flat']);

        $this->assertSame([30000.0, 30000.0, 30000.0], array_column($rows, 'interest'));
    }

    /** @return array<string, array{array<string, mixed>, float}> */
    public static function ratePeriods(): array
    {
        return [
            '24% a year, monthly installments' => [['interest_rate' => 24, 'rate_frequency' => 'annually'], 20000.0],
            '52% a year, weekly installments' => [['interest_rate' => 52, 'rate_frequency' => 'annually', 'tenor_unit' => 'weeks'], 10000.0],
            '3.5% a month, weekly installments' => [['interest_rate' => 3.5, 'tenor_unit' => 'weeks'], 8077.0],
        ];
    }

    #[DataProvider('ratePeriods')]
    public function test_rate_is_converted_to_the_installment_period(array $terms, float $firstInterest): void
    {
        $this->assertSame($firstInterest, $this->rows(1000000, $terms)[0]['interest']);
    }

    public function test_principal_grace_collects_interest_only(): void
    {
        $rows = $this->rows(300000, ['tenor' => 5, 'interest_rate' => 10, 'interest_method' => 'flat', 'grace_period_principal' => 2]);

        $this->assertSame([0.0, 0.0, 100000.0, 100000.0, 100000.0], array_column($rows, 'principal'));
        $this->assertSame([30000.0, 30000.0, 30000.0, 30000.0, 30000.0], array_column($rows, 'interest'));
    }

    public function test_interest_grace_moves_interest_to_the_first_installment_after_it(): void
    {
        $rows = $this->rows(300000, ['tenor' => 3, 'interest_rate' => 10, 'interest_method' => 'flat', 'grace_period_interest' => 1]);

        $this->assertSame([0.0, 60000.0, 30000.0], array_column($rows, 'interest'));
        $this->assertSame(0, $rows[1]['from_period']);
    }

    public function test_grace_as_long_as_the_tenure_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->rows(300000, ['tenor' => 3, 'grace_period_principal' => 3]);
    }

    public function test_every_combination_repays_exactly_the_principal_and_never_goes_negative(): void
    {
        foreach (['flat', 'declining_balance'] as $method) {
            foreach (['equal_installments', 'equal_principal'] as $type) {
                foreach ([0, 0.5, 3.5, 20] as $rate) {
                    foreach ([1, 7, 52] as $tenor) {
                        foreach ([0, 1, 3] as $grace) {
                            foreach ([1000, 333333, 1234567.89] as $amount) {
                                if ($grace >= $tenor) {
                                    continue;
                                }
                                $rows = $this->rows($amount, ['interest_method' => $method, 'amortization_type' => $type, 'interest_rate' => $rate, 'tenor' => $tenor, 'grace_period_principal' => $grace, 'grace_period_interest' => $grace]);

                                $case = compact('method', 'type', 'rate', 'tenor', 'grace', 'amount');
                                $this->assertEqualsWithDelta($amount, array_sum(array_column($rows, 'principal')), 0.001, json_encode($case));
                                $this->assertGreaterThanOrEqual(0, min(array_column($rows, 'principal')), json_encode($case));
                                $this->assertEquals(0, end($rows)['balance'], json_encode($case));
                            }
                        }
                    }
                }
            }
        }
    }

    public function test_effective_rate_compounds_and_includes_the_fees(): void
    {
        $calculator = new LoanScheduleCalculator;
        $rows = $this->rows(1000000);

        // Without fees: 1.02^12 - 1.
        $this->assertEqualsWithDelta(26.82, $calculator->effectiveAnnualRate(1000000, $rows, self::TERMS), 0.01);
        // 3% taken from the payout makes the same loan dearer.
        $this->assertGreaterThan(33, $calculator->effectiveAnnualRate(970000, $rows, self::TERMS));
        $this->assertNull($calculator->effectiveAnnualRate(0, $rows, self::TERMS));
    }
}
