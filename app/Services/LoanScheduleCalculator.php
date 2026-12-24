<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * The one place where installments, interest and the effective rate are worked out.
 * The calculator page, the application preview, applications, disbursement and
 * restructuring all use it, so a client is never quoted one figure and charged another.
 *
 * One installment falls due per tenor unit (a month or a week). Amounts are whole
 * shillings; the last installment absorbs the rounding.
 *
 * @phpstan-type Terms array{interest_rate: float|string, rate_frequency?: string|null, interest_method?: string|null, amortization_type?: string|null, tenor: int|string, tenor_unit?: string|null, grace_period_principal?: int|string|null, grace_period_interest?: int|string|null}
 * @phpstan-type Row array{no: int, from_period: int, period: int, principal: float, interest: float, total: float, balance: float}
 */
class LoanScheduleCalculator
{
    private const PERIODS_PER_YEAR = ['months' => 12, 'weeks' => 52];

    /**
     * During principal grace only interest is due. During interest grace interest still
     * accrues and falls due with the first installment after the grace period. A period
     * with nothing due produces no row; the next row covers it (see from_period).
     *
     * @param  Terms  $terms
     * @return list<Row>
     */
    public function rows(float $principal, array $terms): array
    {
        $tenor = (int) $terms['tenor'];
        $principalGrace = (int) ($terms['grace_period_principal'] ?? 0);
        $interestGrace = (int) ($terms['grace_period_interest'] ?? 0);

        if ($tenor < 1 || $principal <= 0) {
            throw new \InvalidArgumentException('The amount and the tenure must be greater than zero.');
        }
        if (max($principalGrace, $interestGrace) >= $tenor) {
            throw new \InvalidArgumentException('The grace period must be shorter than the tenure.');
        }

        $rate = $this->periodRate($terms);
        $isFlat = ($terms['interest_method'] ?? 'declining_balance') === 'flat';
        $paying = $tenor - $principalGrace;
        $evenPrincipal = round($principal / $paying);
        // Declining balance with equal payments: the standard annuity formula.
        $payment = ! $isFlat && $rate > 0 && ($terms['amortization_type'] ?? 'equal_installments') === 'equal_installments'
            ? round($principal * $rate / (1 - (1 + $rate) ** -$paying))
            : null;

        $rows = [];
        $balance = $principal;
        $deferred = 0.0;
        $coveredTo = 0;

        for ($period = 1; $period <= $tenor; $period++) {
            $interest = round(($isFlat ? $principal : $balance) * $rate);

            $due = match (true) {
                $period <= $principalGrace => 0.0,
                $period === $tenor => $balance,
                $payment !== null => min($balance, max(0, $payment - $interest)),
                default => min($balance, $evenPrincipal),
            };

            if ($period <= $interestGrace) {
                $deferred += $interest;
                $interest = 0.0;
            } else {
                $interest += $deferred;
                $deferred = 0.0;
            }

            $balance = round($balance - $due, 2);

            if ($due + $interest <= 0) {
                continue;
            }

            $rows[] = [
                'no' => count($rows) + 1,
                'from_period' => $interest > 0 ? $coveredTo : $period - 1,
                'period' => $period,
                'principal' => $due,
                'interest' => $interest,
                'total' => round($due + $interest, 2),
                'balance' => $balance,
            ];

            if ($interest > 0) {
                $coveredTo = $period;
            }
        }

        return $rows;
    }

    /** The date a period ends, counted from the start of the loan. */
    public function date(Carbon $start, int $period, ?string $unit): Carbon
    {
        return $unit === 'weeks'
            ? $start->copy()->addWeeks($period)
            : $start->copy()->addMonthsNoOverflow($period);
    }

    /**
     * Interest per installment period as a fraction.
     *
     * @param  Terms  $terms
     */
    public function periodRate(array $terms): float
    {
        return $this->nominalAnnualRate($terms) / 100 / $this->periodsPerYear($terms);
    }

    /**
     * Nominal annual interest rate in percent.
     *
     * @param  Terms  $terms
     */
    public function nominalAnnualRate(array $terms): float
    {
        return (float) $terms['interest_rate'] * (($terms['rate_frequency'] ?? 'monthly') === 'annually' ? 1 : 12);
    }

    /**
     * Effective annual rate in percent including the fees taken from the payout, as GN 679
     * of 2019 reg. 39(2)(d) requires in the loan agreement. Null when the client receives nothing.
     *
     * @param  list<Row>  $rows
     * @param  Terms  $terms
     */
    public function effectiveAnnualRate(float $netReceived, array $rows, array $terms): ?float
    {
        $repaid = array_sum(array_column($rows, 'total'));

        if ($netReceived <= 0) {
            return null;
        }
        if ($repaid <= $netReceived) {
            return 0.0;
        }

        $present = fn (float $rate): float => array_sum(array_map(
            fn (array $row) => $row['total'] / (1 + $rate) ** $row['period'],
            $rows
        ));

        // Bisection: the present value falls steadily as the rate rises.
        [$low, $high] = [0.0, 1.0];
        while ($present($high) > $netReceived) {
            $high *= 2;
        }
        for ($i = 0; $i < 100; $i++) {
            $middle = ($low + $high) / 2;
            $present($middle) > $netReceived ? $low = $middle : $high = $middle;
        }

        return round(((1 + $high) ** $this->periodsPerYear($terms) - 1) * 100, 2);
    }

    /** @param  Terms  $terms */
    private function periodsPerYear(array $terms): int
    {
        return self::PERIODS_PER_YEAR[$terms['tenor_unit'] ?? 'months'] ?? 12;
    }
}
