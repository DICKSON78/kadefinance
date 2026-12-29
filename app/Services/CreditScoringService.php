<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CreditScore;
use App\Models\Loan;
use App\Models\RepaymentSchedule;
use App\Models\SavingsTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A scorecard out of 100 that shows how every point was reached. A part about which nothing is
 * known (no installment has fallen due yet, no income was stated) is left out and the rest
 * carries the score, so a new client is neither punished nor flattered; see `flags`.
 */
class CreditScoringService
{
    public const BANDS = [
        ['min' => 80, 'max' => 100, 'rating' => 'Prime', 'class' => 'green'],
        ['min' => 65, 'max' => 79, 'rating' => 'Acceptable', 'class' => 'teal'],
        ['min' => 46, 'max' => 64, 'rating' => 'Watch', 'class' => 'amber'],
        ['min' => 0, 'max' => 45, 'rating' => 'High_Risk', 'class' => 'red'],
    ];

    /** The parts of the score and the most points each can give. An institution can weigh them otherwise. */
    public const WEIGHTS = ['punctuality' => 35, 'current_standing' => 15, 'affordability' => 25, 'savings' => 12, 'relationship' => 8, 'groups' => 5];

    public const PARTS = ['punctuality' => 'Paying on time', 'current_standing' => 'Loans running now', 'affordability' => 'Ability to repay', 'savings' => 'Saving', 'relationship' => 'History with us', 'groups' => 'Group support'];

    /** @var array<string, int> */
    private array $weights = self::WEIGHTS;

    /** Days after the due date that still count as paid on time (a weekend, a holiday). */
    private const GRACE_DAYS = 3;

    /** With fewer installments behind them than this a client has no record to be called Prime on. */
    private const ENOUGH_INSTALLMENTS = 3;

    /** @return array{min: int, max: int, rating: string, class: string} */
    public function band(int $score): array
    {
        return collect(self::BANDS)->first(fn (array $band) => $score >= $band['min']) ?? self::BANDS[3];
    }

    /**
     * @param  Loan|null  $target  The application being decided; left out, the client's latest waiting one is used.
     * @return array<string, mixed>
     */
    public function assess(Client $client, ?Loan $target = null): array
    {
        $this->weights = DecisionRules::settings((int) $client->institution_id)['weights'];
        $loans = $client->loans()->with('schedules')->orderBy('id')->get();
        $target ??= $loans->whereIn('status', ['Pending', 'Approved_Level1', 'Approved'])->last();
        $running = $loans->whereIn('status', ['Disbursed', 'Active']);
        $due = $loans->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->flatMap->schedules
            ->filter(fn (RepaymentSchedule $schedule) => $schedule->due_date?->lt(today()));

        [$standing, $worst, $overdue] = $this->standing($running);
        $factors = [
            $this->punctuality($due),
            $standing,
            $this->affordability($client, $target, $running),
            $this->savings($client, $target),
            $this->relationship($client, $loans),
            $this->groups($client),
        ];

        $known = array_filter($factors, fn (array $factor) => $factor['points'] !== null && $factor['max'] > 0);
        $most = array_sum(array_column($known, 'max'));
        $score = $most > 0 ? (int) round(array_sum(array_column($known, 'points')) / $most * 100) : 0;

        $flags = [];
        foreach (app(DecisionRules::class)->points($client, $target) as $rule) {
            $score = max(0, min(100, $score + $rule['points']));
            $flags[] = $rule['name'].': '.($rule['points'] > 0 ? '+' : '').$rule['points'].' points.';
        }
        $limit = function (int $ceiling, string $why) use (&$score, &$flags): void {
            $score = min($score, $ceiling);
            $flags[] = $why;
        };

        if ($loans->contains('status', 'Written_Off')) {
            $limit(25, 'An earlier loan was written off.');
        }
        if ($worst > 90) {
            $limit(25, "A running loan is {$worst} days late.");
        } elseif ($worst > 30) {
            $limit(45, "A running loan is {$worst} days late.");
        }
        if (($factors[2]['share'] ?? 0) > 100) {
            $limit(45, 'The installments are more than what is left each month after living costs.');
        }
        if ($due->count() < self::ENOUGH_INSTALLMENTS) {
            $limit(79, 'Little or no repayment record here yet: rely on guarantors, collateral and a visit.');
        }
        if ($factors[2]['points'] === null) {
            $flags[] = 'Income and living costs are not recorded, so ability to repay was not scored.';
        }
        if ($running->count() >= 3) {
            $flags[] = 'The client already has '.$running->count().' running loans.';
        }

        $band = $this->band($score);

        return [
            'client_id' => $client->id,
            'loan_id' => $target?->id,
            'loan_no' => $target?->loan_no,
            'score' => $score,
            'rating' => $band['rating'],
            'rating_class' => $band['class'],
            'factors' => array_map(fn (array $factor) => array_diff_key($factor, ['share' => 1]), $factors),
            'flags' => $flags,
            'overdue' => $overdue,
            'recommendation' => match (true) {
                $score >= 65 => 'Proceed on normal terms.',
                $score >= 46 => 'Proceed only with a guarantor or collateral, or lend a smaller amount.',
                default => 'Do not lend on these terms. Refer to the credit committee.',
            },
            'computed_at' => now()->toDateTimeString(),
        ];
    }

    public function assessAndStore(Client $client, ?Loan $target = null, string $source = 'scorecard'): CreditScore
    {
        $data = $this->assess($client, $target);

        return CreditScore::create([
            'institution_id' => $client->institution_id,
            'client_id' => $client->id,
            'loan_id' => $data['loan_id'],
            'score' => $data['score'],
            'rating' => $data['rating'],
            'factors' => ['items' => $data['factors'], 'flags' => $data['flags']],
            'summary' => $data['recommendation'],
            'source' => $source,
            'generated_by' => Auth::id(),
        ]);
    }

    /** @return list<object{loan: Loan, dpd: int, overdue: float, score: CreditScore|null}> Running loans with an installment past due, latest first. */
    public function watchlist(): array
    {
        $loans = Loan::whereIn('status', ['Disbursed', 'Active'])
            ->whereHas('schedules', fn ($query) => $query->where('balance', '>', 0)->whereDate('due_date', '<', today()))
            ->with(['client', 'product', 'schedules'])->get();
        $scores = CreditScore::whereIn('client_id', $loans->pluck('client_id'))->orderBy('id')->get()->keyBy('client_id');

        return $loans->map(function (Loan $loan) use ($scores): object {
            $late = $this->late($loan);

            return (object) [
                'loan' => $loan,
                'dpd' => (int) $late->min('due_date')?->diffInDays(today()),
                'overdue' => $late->sum(fn (RepaymentSchedule $schedule) => $schedule->unpaid()),
                'score' => $scores->get($loan->client_id),
            ];
        })->sortByDesc('dpd')->values()->all();
    }

    /**
     * @param  list<object>  $watchlist
     * @return list<list<mixed>>
     */
    public function csvRows(array $watchlist): array
    {
        return [
            ['Loan No', 'Client No', 'Client Name', 'Product', 'Principal (TZS)', 'Outstanding (TZS)', 'Overdue (TZS)', 'Days Past Due', 'Score', 'Rating'],
            ...array_map(fn (object $row): array => [
                $row->loan->loan_no, $row->loan->client?->client_no, $row->loan->client?->full_name, $row->loan->product?->name,
                (float) $row->loan->disbursed_amount, $row->loan->schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->unpaid()), $row->overdue, $row->dpd,
                $row->score?->score, $row->score?->rating ?? 'Not assessed',
            ], $watchlist),
        ];
    }

    /** @return Collection<int, RepaymentSchedule> */
    private function late(Loan $loan): Collection
    {
        return $loan->schedules->filter(fn (RepaymentSchedule $schedule) => $schedule->due_date?->lt(today()) && ! $schedule->isFullyPaid());
    }

    /** @return array<string, mixed> */
    private function factor(string $key, string $label, int $max, ?float $part, string $detail): array
    {
        $max = $this->weights[$key] ?? $max;

        return ['key' => $key, 'label' => $label, 'max' => $max, 'points' => $part === null ? null : (int) round($max * min(1, max(0, $part))), 'detail' => $detail];
    }

    /** @param  Collection<int, RepaymentSchedule>  $due */
    private function punctuality(Collection $due): array
    {
        $onTime = $due->filter(fn (RepaymentSchedule $schedule) => $schedule->isFullyPaid()
            && ($schedule->paid_at === null || $schedule->paid_at->startOfDay()->lte($schedule->due_date->copy()->addDays(self::GRACE_DAYS))))->count();

        return $this->factor('punctuality', 'Paying on time', 35, $due->isEmpty() ? null : $onTime / $due->count(),
            $due->isEmpty() ? 'No installment has fallen due yet' : "{$onTime} of {$due->count()} installments paid within ".self::GRACE_DAYS.' days of the due date');
    }

    /**
     * @param  Collection<int, Loan>  $running
     * @return array{0: array<string, mixed>, 1: int, 2: float} The factor, the worst days late and the amount late.
     */
    private function standing(Collection $running): array
    {
        $late = $running->flatMap(fn (Loan $loan) => $this->late($loan));
        $worst = (int) $late->min('due_date')?->diffInDays(today());
        $overdue = (float) $late->sum(fn (RepaymentSchedule $schedule) => $schedule->unpaid());

        return [
            $this->factor('current_standing', 'Loans running now', 15, $running->isEmpty() ? null : 1 - $worst / 30, match (true) {
                $running->isEmpty() => 'No running loan',
                $overdue > 0 => 'TZS '.number_format($overdue)." late, the oldest by {$worst} days",
                default => $running->count().' running, nothing late',
            }),
            $worst, $overdue,
        ];
    }

    /**
     * How much of what is left each month the installments take. Up to a third is comfortable,
     * and nothing is left for the unexpected at all of it.
     *
     * @param  Collection<int, Loan>  $running
     */
    private function affordability(Client $client, ?Loan $target, Collection $running): array
    {
        $income = $target?->monthly_income ?? $client->monthly_income;
        if ($income === null || (! $target && $running->isEmpty())) {
            return [...$this->factor('affordability', 'Ability to repay', 25, null, $income === null ? 'Income is not recorded' : 'No loan to measure'), 'share' => null];
        }

        $left = $income - ($target?->monthly_expenses ?? $client->monthly_expenses) - (float) $target?->other_installments + ($target?->coBorrowersCapacity() ?? 0);
        $installments = $running->sum(fn (Loan $loan) => $loan->monthlyInstallment()) + ($target?->monthlyInstallment() ?? 0);
        $share = $left > 0 ? round($installments / $left * 100) : 999;

        return [
            ...$this->factor('affordability', 'Ability to repay', 25, 1 - ($share - 33) / 67,
                $left > 0 ? 'Installments of TZS '.number_format($installments)." a month take {$share}% of the TZS ".number_format($left).' left after living costs' : 'Nothing is left after living costs'),
            'share' => $share,
        ];
    }

    /** Half for what is saved against the loan asked for, half for saving every month. */
    private function savings(Client $client, ?Loan $target): array
    {
        $accounts = $client->savingsAccounts()->where('status', 'Active')->get(['id', 'balance']);
        $balance = (float) $accounts->sum('balance');
        $goal = max(100000, 0.2 * (float) ($target?->applied_amount ?? 500000));
        $months = SavingsTransaction::whereIn('savings_account_id', $accounts->pluck('id'))->where('type', 'Deposit')->whereNull('reversed_at')
            ->where('created_at', '>=', today()->subMonthsNoOverflow(6))->pluck('created_at')->unique(fn ($date) => $date->format('Y-m'))->count();

        return $this->factor('savings', 'Saving', 12, min(1, $balance / $goal) / 2 + min(1, $months / 6) / 2,
            $accounts->isEmpty() ? 'No savings account' : 'TZS '.number_format($balance)." saved, deposits in {$months} of the last 6 months");
    }

    /** @param  Collection<int, Loan>  $loans */
    private function relationship(Client $client, Collection $loans): array
    {
        $months = (int) $client->created_at?->diffInMonths(now());
        $finished = $loans->where('status', 'Paid')->count();

        return $this->factor('relationship', 'History with us', 8, min(1, $months / 12) / 2 + min(1, $finished / 2) / 2,
            "Client for {$months} month(s), {$finished} loan(s) fully repaid");
    }

    private function groups(Client $client): array
    {
        $groups = $client->groups()->get();
        $shares = $groups->sum(fn ($group) => (float) $group->pivot->share_capital);

        return $this->factor('groups', 'Group support', 5, ($groups->isNotEmpty() ? 0.6 : 0) + ($shares > 0 ? 0.4 : 0),
            $groups->isEmpty() ? 'Not in a group' : 'In '.$groups->count().' group(s)'.($shares > 0 ? ', TZS '.number_format($shares).' in shares' : ''));
    }
}
