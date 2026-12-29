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
 * @phpstan-type Terms array{interest_rate: float|string, rate_frequency?: string|null, interest_method?: string|null, amortization_type?: string|null, tenor: int|string, tenor_unit?: string|null, grace_period_principal?: int|string|null, grace_period_interest?: int|string|null, round_to?: int|string|null, day_count?: string|null, broken_interest?: bool|null, installment_fee?: float|string|null, installment_fee_pct?: float|string|null, down_payment_pct?: float|string|null, start?: Carbon|null, first_due_on?: Carbon|null}
 * @phpstan-type Row array{no: int, from_period: int, period: int, principal: float, interest: float, fees: float, total: float, balance: float}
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

        $down = round($principal * (float) ($terms['down_payment_pct'] ?? 0) / 100);
        $principal = round($principal - $down, 2);
        $rows = $this->installments($principal, $terms, $this->payment($principal, $terms));
        if ($down <= 0) {
            return $rows;
        }

        return [
            ['no' => 1, 'from_period' => 0, 'period' => 0, 'principal' => $down, 'interest' => 0.0, 'fees' => 0.0, 'total' => $down, 'balance' => $principal],
            ...array_map(fn (array $row) => [...$row, 'no' => $row['no'] + 1], $rows),
        ];
    }

    /**
     * @param  Terms  $terms
     * @return list<Row>
     */
    private function installments(float $principal, array $terms, ?float $payment): array
    {
        $tenor = (int) $terms['tenor'];
        $principalGrace = (int) ($terms['grace_period_principal'] ?? 0);
        $interestGrace = (int) ($terms['grace_period_interest'] ?? 0);
        $isFlat = ($terms['interest_method'] ?? 'declining_balance') === 'flat';
        $evenPrincipal = round($principal / ($tenor - $principalGrace));
        $step = (int) ($terms['round_to'] ?? 0);
        $rates = $this->ratesOfPeriods($terms);
        $broken = $this->brokenRate($terms);

        $rows = [];
        $balance = $principal;
        $deferred = 0.0;
        $coveredTo = 0;

        for ($period = 1; $period <= $tenor; $period++) {
            $interest = round(($isFlat ? $principal : $balance) * $rates[$period]);

            $due = match (true) {
                $period <= $principalGrace => 0.0,
                $period === $tenor => $balance,
                $payment !== null => min($balance, max(0, $payment - $interest)),
                default => min($balance, $evenPrincipal),
            };
            if ($step > 0 && $due > 0 && $due < $balance) {
                // Round what is paid, not its parts; the last installment takes the difference.
                $due = min($balance, max(0, ceil(($due + $interest) / $step) * $step - $interest));
            }
            if ($period === 1) {
                $interest = max(0, $interest + round($principal * $broken));
            }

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

            $fees = round((float) ($terms['installment_fee'] ?? 0) + ($due + $interest) * (float) ($terms['installment_fee_pct'] ?? 0) / 100);
            $rows[] = [
                'no' => count($rows) + 1,
                'from_period' => $interest > 0 ? $coveredTo : $period - 1,
                'period' => $period,
                'principal' => $due,
                'interest' => $interest,
                'fees' => $fees,
                'total' => round($due + $interest + $fees, 2),
                'balance' => $balance,
            ];

            if ($interest > 0) {
                $coveredTo = $period;
            }
        }

        return $rows;
    }

    /**
     * The equal payment of a declining balance: the standard annuity formula, or, when the
     * days of each period are counted, the payment that leaves nothing for the last installment to make up.
     *
     * @param  Terms  $terms
     */
    private function payment(float $principal, array $terms): ?float
    {
        $rate = $this->periodRate($terms);
        if (($terms['interest_method'] ?? 'declining_balance') === 'flat' || $rate <= 0 || ($terms['amortization_type'] ?? 'equal_installments') !== 'equal_installments') {
            return null;
        }
        $paying = (int) $terms['tenor'] - (int) ($terms['grace_period_principal'] ?? 0);
        $payment = $principal * $rate / (1 - (1 + $rate) ** -$paying);
        if (! $this->countsDays($terms)) {
            return round($payment);
        }

        $rates = array_slice($this->ratesOfPeriods($terms), (int) ($terms['grace_period_principal'] ?? 0));
        $worth = 0.0;
        $factor = 1.0;
        foreach ($rates as $one) {
            $factor /= 1 + $one;
            $worth += $factor;
        }

        return round($principal / $worth);
    }

    /** @param  Terms  $terms */
    private function countsDays(array $terms): bool
    {
        return ($terms['day_count'] ?? 'periods') !== 'periods';
    }

    /**
     * Interest of each period as a fraction, counted from 1.
     *
     * @param  Terms  $terms
     * @return array<int, float>
     */
    private function ratesOfPeriods(array $terms): array
    {
        $tenor = (int) $terms['tenor'];
        if (! $this->countsDays($terms)) {
            return array_fill(1, $tenor, $this->periodRate($terms));
        }
        $start = ($terms['start'] ?? null)?->copy() ?? Carbon::today();
        $perYear = $this->nominalAnnualRate($terms) / 100;
        $rates = [];
        for ($period = 1; $period <= $tenor; $period++) {
            $from = $this->date($start, $period - 1, $terms['tenor_unit'] ?? 'months', $terms['first_due_on'] ?? null);
            $to = $this->date($start, $period, $terms['tenor_unit'] ?? 'months', $terms['first_due_on'] ?? null);
            $year = ['actual_360' => 360, 'actual_actual' => $from->isLeapYear() ? 366 : 365][$terms['day_count']] ?? 365;
            $rates[$period] = $perYear * $from->diffInDays($to) / $year;
        }

        return $rates;
    }

    /**
     * Interest of the days by which the first period is longer (or, below zero, shorter) than the others.
     *
     * @param  Terms  $terms
     */
    private function brokenRate(array $terms): float
    {
        $start = $terms['start'] ?? null;
        $first = $terms['first_due_on'] ?? null;
        if (! $start || ! $first || ! ($terms['broken_interest'] ?? true) || $this->countsDays($terms)) {
            return 0.0;
        }
        $whole = ($terms['tenor_unit'] ?? 'months') === 'weeks' ? $first->copy()->subWeek() : $first->copy()->subMonthNoOverflow();

        return $this->nominalAnnualRate($terms) / 100 * $start->copy()->startOfDay()->diffInDays($whole->startOfDay()) / 365;
    }

    /** The date a period ends, counted from the start of the loan, or from the day the first installment is due when one was chosen. */
    public function date(Carbon $start, int $period, ?string $unit, ?Carbon $firstDue = null): Carbon
    {
        if ($firstDue && $period > 0) {
            [$start, $period] = [$firstDue, $period - 1];
        }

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
        return (float) $terms['interest_rate'] * match ($terms['rate_frequency'] ?? 'monthly') {
            'annually' => 1,
            // One charge for the whole loan, however long it runs.
            'once' => $this->periodsPerYear($terms) / max(1, (int) ($terms['tenor'] ?? $this->periodsPerYear($terms))),
            default => 12,
        };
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

    /**
     * The deposit a borrower left with us comes back at the end, so it makes the last payment smaller.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    public function lessDeposit(array $rows, float $deposit): array
    {
        if ($deposit > 0) {
            $rows[array_key_last($rows)]['total'] -= $deposit;
        }

        return $rows;
    }

    /** @param  Terms  $terms */
    private function periodsPerYear(array $terms): int
    {
        return self::PERIODS_PER_YEAR[$terms['tenor_unit'] ?? 'months'] ?? 12;
    }
}
