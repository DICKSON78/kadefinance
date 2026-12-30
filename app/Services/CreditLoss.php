<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Support\Tenant;
use Carbon\CarbonImmutable;

/**
 * Expected credit loss as IFRS 9 asks: what is likely to be lost, worked out from what happened to the
 * institution's own loans before. The Zanzibar regulations of 2025 (reg. 43) want it every quarter.
 *
 * Stage 1: up to 30 days late, loss expected from defaults of the next 12 months.
 * Stage 2: 31 to 90 days late, or under watch after a restructure: loss over the rest of the loan.
 * Stage 3: more than 90 days late: the loan is in default.
 *
 * Loss = chance of default x share lost x what is owed, brought back to today's money at the loan's own rate.
 */
class CreditLoss
{
    public const METHOD = 'provision_method';

    public const SETTINGS = 'credit_loss';

    /** Days late from which a loan counts as in default (IFRS 9, B5.5.37). */
    private const DEFAULT_DAYS = 90;

    /** Fewer loans than this say too little, and the institution's own figures are used instead. */
    public const ENOUGH_LOANS = 30;

    public const ENOUGH_DEFAULTS = 10;

    /** Until there is enough history: the rates of GN 679 of 2019, reg. 45 for current and substandard loans, with everything lost. */
    private const START = ['pd1' => 1.0, 'pd2' => 25.0, 'lgd' => 100.0, 'adjust' => 0.0, 'reason' => null, 'floor' => null];

    public function __construct(private readonly LoanBook $book, private readonly InterestEarned $interest, private readonly LoanScheduleCalculator $calculator, private readonly LoanClasses $classes) {}

    public static function isOn(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::METHOD) === 'ecl';
    }

    /** @return array{pd1: float, pd2: float, lgd: float, adjust: float, reason: string|null, floor: bool} */
    public static function settings(Institution $institution): array
    {
        $own = [...self::START, ...(json_decode((string) InstitutionSetting::getValue($institution->id, self::SETTINGS), true) ?: [])];
        // On the mainland the percentages of reg. 45 are a minimum, whatever the expected loss is.
        $own['floor'] ??= ! self::inZanzibar($institution);

        return $own;
    }

    public static function inZanzibar(Institution $institution): bool
    {
        return preg_match('/unguja|pemba|zanzibar|mjini magharibi/i', (string) $institution->region?->name) === 1;
    }

    /**
     * What the institution's own loans say: of the loans that ran 12 to 24 months ago, how many were in
     * default within the year after, and how much of a defaulted loan never came back.
     *
     * @return array{pd1: float|null, pd2: float|null, lgd: float|null, loans1: int, loans2: int, defaults: int}
     */
    public function history(CarbonImmutable $date): array
    {
        $dates = collect(range(0, 24, 3))->mapWithKeys(fn (int $back) => [$back => $date->subMonthsNoOverflow($back)])->all();
        $seen = [1 => 0, 2 => 0];
        $loans = [1 => [], 2 => []];
        $failed = [1 => 0, 2 => 0];
        $exposure = 0.0;
        $back = 0.0;
        $defaults = 0;

        $this->book->follow($dates, function (Loan $loan, array $positions) use ($dates, &$seen, &$loans, &$failed, &$exposure, &$back, &$defaults): void {
            $isDown = fn (int $month): bool => ($positions[$month]['days'] ?? 0) > self::DEFAULT_DAYS;
            foreach ([24, 21, 18, 15, 12] as $month) {
                if (! isset($positions[$month]) || $isDown($month)) {
                    continue;
                }
                $stage = $positions[$month]['days'] > 30 ? 2 : 1;
                $seen[$stage]++;
                $loans[$stage][$loan->id] = true;
                $lost = $loan->written_off_at?->gt($dates[$month]) && $loan->written_off_at->lte($dates[$month - 12]);
                $failed[$stage] += $lost || collect([3, 6, 9, 12])->contains(fn (int $later) => $isDown($month - $later)) ? 1 : 0;
            }

            // The first time it was seen in default, at least six months ago, and what came in since.
            $first = collect([24, 21, 18, 15, 12, 9, 6])->first($isDown);
            if ($first !== null) {
                $defaults++;
                $exposure += $positions[$first]['principal'];
                $rate = $this->yearlyRate($loan);
                $worth = fn (float $amount, \DateTimeInterface $on): float => $amount / (1 + $rate) ** max(0, $dates[$first]->diffInDays($on) / 365);
                $back += LoanRepayment::where('loan_id', $loan->id)->whereDate('payment_date', '>', $dates[$first])->whereDate('payment_date', '<=', $dates[0])->get()->sum(fn (LoanRepayment $payment) => $worth((float) $payment->principal, $payment->payment_date))
                    + LoanRecovery::standing()->where('loan_id', $loan->id)->whereDate('paid_on', '<=', $dates[0])->get()->sum(fn (LoanRecovery $recovery) => $worth((float) $recovery->amount, $recovery->paid_on));
            }
        });

        // The same loan is looked at on several dates, but it says enough only as one loan. Half a default is added, so that luck in a short history is not read as no risk at all.
        $chance = fn (int $stage): ?float => count($loans[$stage]) < self::ENOUGH_LOANS ? null : round(($failed[$stage] + 0.5) / ($seen[$stage] + 1) * 100, 4);

        return [
            'pd1' => $chance(1), 'pd2' => $chance(2), 'lgd' => $defaults < self::ENOUGH_DEFAULTS || $exposure <= 0 ? null : round(max(0, min(1, 1 - $back / $exposure)) * 100, 4),
            'loans1' => count($loans[1]), 'loans2' => count($loans[2]), 'defaults' => $defaults,
        ];
    }

    /**
     * The loss expected on every running loan.
     *
     * @param  list<array{classification: string, min: int, max: int|null, rate: float}>  $bands  The percentages of the regulator, for the lowest amount.
     * @return array{rows: list<array{loan: Loan, stage: int, owed: float, chance: float, share: float, expected: float, lowest: float, amount: float}>, used: array{pd1: float, pd2: float, lgd: float}, history: array<string, float|int|null>, settings: array<string, mixed>}
     */
    public function calculate(string $asOf, array $bands): array
    {
        $date = CarbonImmutable::parse($asOf)->startOfDay();
        $institution = Tenant::institution();
        $settings = self::settings($institution);
        $history = $this->history($date);
        $used = ['pd1' => $history['pd1'] ?? $settings['pd1'], 'pd2' => $history['pd2'] ?? $settings['pd2'], 'lgd' => $history['lgd'] ?? $settings['lgd']];
        // A loan that is already late cannot be the safer one.
        $used['pd2'] = max($used['pd1'], $used['pd2']);
        $earned = InterestEarned::isOn($institution->id) ? $this->interest->loans($institution->id, $date)->mapWithKeys(fn (array $row) => [$row['loan']->id => $row['due']]) : collect();

        $book = $this->book->at($date);
        $places = $this->classes->place($book, $bands, $date, $this->classes->perClient($institution->id));
        $rows = $book->map(function (array $position) use ($date, $bands, $places, $settings, $used, $earned): array {
            $loan = $position['loan'];
            $watched = $this->classes->isWatched($loan, $date);
            $own = round($position['principal'] - $loan->partnerPrincipal($position['principal']), 2);
            $owed = round($own + ($earned[$loan->id] ?? 0), 2);
            $stage = match (true) {
                $position['days'] > self::DEFAULT_DAYS => 3,
                $position['days'] > 30 || $watched => 2,
                default => 1,
            };
            $years = max(0, $date->diffInDays($loan->maturity_date ?? $date, false)) / 365;
            $chance = match ($stage) {
                1 => $used['pd1'] / 100,
                2 => 1 - (1 - $used['pd2'] / 100) ** max(1, $years),
                3 => 1.0,
            };
            $chance = min(1.0, $chance * ($stage === 3 ? 1 : 1 + $settings['adjust'] / 100));
            // On average the money is lost halfway through the time that is looked at.
            $wait = match ($stage) {
                1 => min(1, $years) / 2, 2 => $years / 2, 3 => 0
            };
            $expected = round($owed * $chance * $used['lgd'] / 100 / (1 + $this->yearlyRate($loan)) ** $wait, 2);
            $lowest = $settings['floor'] ? round($own * $bands[$places[$loan->id]]['rate'], 2) : 0.0;

            return ['loan' => $loan, 'stage' => $stage, 'owed' => $owed, 'chance' => $chance, 'share' => $used['lgd'] / 100, 'expected' => $expected, 'lowest' => $lowest, 'amount' => max($expected, $lowest)];
        });

        return ['rows' => $rows->all(), 'used' => $used, 'history' => $history, 'settings' => $settings];
    }

    private function yearlyRate(Loan $loan): float
    {
        return $this->calculator->nominalAnnualRate($loan->terms()) / 100;
    }
}
