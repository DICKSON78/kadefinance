<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Client;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Every branch over one period, against the period of the same length just before it, with a ranking.
 * Income and expenses are read from the posted journals, so they agree with the income statement.
 */
class BranchPerformance
{
    /**
     * What the score is made of. For each part a branch scores its share of the best branch
     * (best = 100). Growth can be negative, so it is placed between the worst (0) and the best (100).
     */
    public const SCORE_PARTS = [
        'income' => 'Income',
        'disbursed' => 'Money lent',
        'collection_rate' => 'Collection rate',
        'quality' => 'Loans not late',
        'income_growth' => 'Income growth',
    ];

    private const PAID_OUT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    private const OPEN = ['Disbursed', 'Active'];

    public readonly CarbonImmutable $previousStart;

    public readonly CarbonImmutable $previousEnd;

    public function __construct(public readonly CarbonImmutable $start, public readonly CarbonImmutable $end)
    {
        $days = (int) $start->diffInDays($end) + 1;
        $this->previousEnd = $start->subDay();
        $this->previousStart = $this->previousEnd->subDays($days - 1);
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @return Collection<int, array<string, mixed>> Best first, unranked branches last.
     */
    public function compare(Collection $branches): Collection
    {
        $now = $this->movements($this->start, $this->end);
        $before = $this->movements($this->previousStart, $this->previousEnd);
        $standing = $this->standing();

        $rows = $branches->map(function (Branch $branch) use ($now, $before, $standing): array {
            $figures = $this->figures($now, $branch->id);
            $previous = $this->figures($before, $branch->id);
            $figures['income_growth'] = self::change($figures['income'], $previous['income']);

            foreach ($standing as $name => $values) {
                $figures[$name] = (float) ($values[$branch->id] ?? 0);
            }
            $figures['par'] = $figures['portfolio'] > 0 ? round($figures['at_risk'] / $figures['portfolio'] * 100, 1) : null;
            $figures['quality'] = $figures['par'] === null ? null : 100 - $figures['par'];

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'active' => $branch->is_active,
                'region' => $branch->region?->name,
                'institution' => $branch->institution?->name,
                'figures' => $figures,
                'previous' => $previous,
                'change' => collect($previous)->map(fn ($value, string $name) => self::change($figures[$name], $value))->all(),
            ];
        });

        return $this->rank($rows->values()->all());
    }

    /** Movements that belong to no branch, so that nothing goes missing without a word. */
    public function unassigned(): array
    {
        return $this->figures($this->movements($this->start, $this->end), 0);
    }

    /** Percentage change; null when there is nothing to compare with. */
    public static function change(?float $now, ?float $before): ?float
    {
        return $now === null || ! $before ? null : round(($now - $before) / abs($before) * 100, 1);
    }

    /** @return array{labels: list<string>, monthly: bool, collected: array<int, list<float>>, disbursed: array<int, list<float>>} */
    public function trend(bool $previous = false): array
    {
        [$start, $end] = $previous ? [$this->previousStart, $this->previousEnd] : [$this->start, $this->end];
        $monthly = $this->start->diffInDays($this->end) > 62;
        $format = $monthly ? 'Y-m' : 'Y-m-d';

        $buckets = [];
        for ($day = $start; $day->lte($end); $day = $monthly ? $day->startOfMonth()->addMonth() : $day->addDay()) {
            $buckets[] = $day->format($format);
        }

        $series = fn (Builder $query, string $date): array => $query->selectRaw("{$date} as day")->groupBy('branch', 'day')->get()
            ->groupBy('branch')
            ->map(function (Collection $rows) use ($buckets, $format): array {
                $totals = $rows->groupBy(fn (object $row) => CarbonImmutable::parse($row->day)->format($format))->map->sum('value');

                return array_map(fn (string $bucket) => round((float) ($totals[$bucket] ?? 0)), $buckets);
            })->all();

        return [
            'labels' => array_map(fn (string $bucket) => CarbonImmutable::parse($bucket)->locale('en')->format($monthly ? 'M Y' : 'd M'), $buckets),
            'monthly' => $monthly,
            'collected' => $series($this->collected($start, $end), 'loan_repayments.payment_date'),
            'disbursed' => $series($this->disbursed($start, $end), 'loans.disbursement_date'),
        ];
    }

    /** @return Collection<int, Collection<int, object>> Money lent in the period by product: branch => rows of label, value, count. */
    public function products(): Collection
    {
        return $this->disbursed($this->start, $this->end)
            ->join('loan_products', 'loan_products.id', '=', 'loans.product_id')
            ->selectRaw('loan_products.name as label, COUNT(*) as count')
            ->groupBy('branch', 'loan_products.name')->orderByDesc('value')->get()->groupBy('branch');
    }

    /** @return Collection<int, Collection<int, object>> Money lent in the period by loan officer. */
    public function officers(): Collection
    {
        return $this->disbursed($this->start, $this->end)
            ->join('users', 'users.id', '=', 'loans.loan_officer_id')
            ->selectRaw('users.name as label, COUNT(*) as count')
            ->groupBy('branch', 'users.id', 'users.name')->orderByDesc('value')->get()->groupBy('branch');
    }

    /** @return Collection<string, float> Repayments of one branch by the way they were paid. */
    public function collectedByMethod(int $branchId): Collection
    {
        return $this->collected($this->start, $this->end)->where('loans.branch_id', $branchId)
            ->addSelect('loan_repayments.payment_method')->groupBy('branch', 'loan_repayments.payment_method')
            ->orderByDesc('value')->pluck('value', 'payment_method');
    }

    /** @return Collection<string, float> Income or expenses of one branch by account. */
    public function byAccount(int $branchId, string $type): Collection
    {
        return $this->ledger($type, $this->start, $this->end)->where('journal_entries.branch_id', $branchId)
            ->addSelect('coas.name')->groupBy('branch', 'coas.id', 'coas.name')
            ->orderByDesc('value')->pluck('value', 'name');
    }

    /** @return array<string, Collection<int, float>> What happened between two dates: figure => branch => value. */
    private function movements(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $byBranch = fn (Builder $query) => $query->groupBy('branch')->pluck('value', 'branch');

        // Only what has already fallen due can be expected to be paid.
        $due = fn (string $column) => RepaymentSchedule::query()->toBase()->join('loans', 'loans.id', '=', 'repayment_schedules.loan_id')
            ->whereIn('loans.status', self::PAID_OUT)
            ->whereDate('repayment_schedules.due_date', '>=', $start)
            ->whereDate('repayment_schedules.due_date', '<=', $end->min(today()))
            ->selectRaw("COALESCE(loans.branch_id, 0) as branch, SUM(repayment_schedules.{$column}) as value");

        return [
            'income' => $byBranch($this->ledger('Income', $start, $end)),
            'expenses' => $byBranch($this->ledger('Expense', $start, $end)),
            'disbursed' => $byBranch($this->disbursed($start, $end)),
            'loans' => $byBranch($this->loansPaidOut($start, $end)->selectRaw('COALESCE(loans.branch_id, 0) as branch, COUNT(*) as value')),
            'collected' => $byBranch($this->collected($start, $end)),
            'new_clients' => $byBranch(Client::query()->toBase()->whereDate('created_at', '>=', $start)->whereDate('created_at', '<=', $end)
                ->selectRaw('COALESCE(branch_id, 0) as branch, COUNT(*) as value')),
            'due' => $byBranch($due('total')),
            'due_paid' => $byBranch($due('paid_total')),
        ];
    }

    /** @return array<string, Collection<int, float>> How each branch stands today, whatever the period. */
    private function standing(): array
    {
        $open = fn () => Loan::query()->toBase()->whereIn('loans.status', self::OPEN);
        $principal = fn () => $open()->join('repayment_schedules', 'repayment_schedules.loan_id', '=', 'loans.id')
            ->selectRaw('COALESCE(loans.branch_id, 0) as branch, SUM(repayment_schedules.principal - repayment_schedules.paid_principal) as value')
            ->groupBy('branch');

        return [
            'portfolio' => $principal()->pluck('value', 'branch'),
            // The whole unpaid principal of a loan is at risk once one installment is late.
            'at_risk' => $principal()->whereExists(fn (Builder $late) => $late->from('repayment_schedules as late')
                ->whereColumn('late.loan_id', 'loans.id')->where('late.balance', '>', 0)->whereDate('late.due_date', '<', today()))
                ->pluck('value', 'branch'),
            'borrowers' => $open()->selectRaw('COALESCE(branch_id, 0) as branch, COUNT(DISTINCT client_id) as value')->groupBy('branch')->pluck('value', 'branch'),
            'savings' => SavingsAccount::query()->toBase()->where('status', 'Active')
                ->selectRaw('COALESCE(branch_id, 0) as branch, SUM(balance) as value')->groupBy('branch')->pluck('value', 'branch'),
            'waiting' => Loan::query()->toBase()->where('status', 'Pending')
                ->selectRaw('COALESCE(branch_id, 0) as branch, COUNT(*) as value')->groupBy('branch')->pluck('value', 'branch'),
            'staff' => User::query()->toBase()->where('is_active', true)->whereNotNull('branch_id')
                ->selectRaw('branch_id as branch, COUNT(*) as value')->groupBy('branch_id')->pluck('value', 'branch'),
        ];
    }

    /**
     * @param  array<string, Collection<int, float>>  $movements
     * @return array<string, float|null>
     */
    private function figures(array $movements, int $branchId): array
    {
        $row = array_map(fn (Collection $values) => (float) ($values[$branchId] ?? 0), $movements);
        $row['net'] = $row['income'] - $row['expenses'];
        $row['collection_rate'] = $row['due'] > 0 ? round($row['due_paid'] / $row['due'] * 100, 1) : null;

        return $row;
    }

    /**
     * Only active branches that lent, collected, earned or still have loans out are ranked.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function rank(array $rows): Collection
    {
        $ranked = array_filter($rows, fn (array $row) => $row['active']
            && array_filter([$row['figures']['income'], $row['figures']['disbursed'], $row['figures']['collected'], $row['figures']['portfolio']], fn ($value) => $value > 0));
        $points = array_fill_keys(array_keys($ranked), []);

        foreach (array_keys(self::SCORE_PARTS) as $part) {
            $values = array_filter(array_map(fn (array $row) => $row['figures'][$part], $ranked), fn ($value) => $value !== null);
            if (! $values) {
                continue;
            }

            [$min, $max] = [min($values), max($values)];
            foreach ($values as $index => $value) {
                $points[$index][$part] = (int) round(match (true) {
                    $min >= 0 => $max > 0 ? $value / $max * 100 : 0,
                    $max > $min => ($value - $min) / ($max - $min) * 100,
                    default => 100,
                });
            }
        }

        foreach ($rows as $index => &$row) {
            $parts = $points[$index] ?? [];
            $row += ['score_parts' => $parts, 'score' => $parts ? (int) round(array_sum($parts) / count($parts)) : null, 'rank' => null];
        }
        unset($row);

        [$first, $last] = collect($rows)->partition(fn (array $row) => $row['score'] !== null);

        return $first->sortBy([['score', 'desc'], ['figures.income', 'desc'], ['id', 'asc']])->values()
            ->map(fn (array $row, int $place) => ['rank' => $place + 1] + $row)
            ->concat($last->values());
    }

    private function ledger(string $type, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        $sum = $type === 'Income' ? 'journal_entry_lines.credit - journal_entry_lines.debit' : 'journal_entry_lines.debit - journal_entry_lines.credit';

        return JournalEntry::query()->toBase()
            ->join('journal_entry_lines', 'journal_entry_lines.journal_id', '=', 'journal_entries.id')
            ->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.status', 'Posted')->where('coas.type', $type)
            ->where(fn ($kind) => $kind->whereNull('journal_entries.reference_type')->orWhereNotIn('journal_entries.reference_type', YearEnd::TYPES))
            ->whereDate('journal_entries.entry_date', '>=', $start)->whereDate('journal_entries.entry_date', '<=', $end)
            ->selectRaw("COALESCE(journal_entries.branch_id, 0) as branch, SUM({$sum}) as value");
    }

    private function loansPaidOut(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Loan::query()->toBase()->whereIn('loans.status', self::PAID_OUT)
            ->whereDate('loans.disbursement_date', '>=', $start)->whereDate('loans.disbursement_date', '<=', $end);
    }

    private function disbursed(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->loansPaidOut($start, $end)->selectRaw('COALESCE(loans.branch_id, 0) as branch, SUM(loans.disbursed_amount) as value');
    }

    private function collected(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return LoanRepayment::query()->toBase()->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
            ->whereDate('loan_repayments.payment_date', '>=', $start)->whereDate('loan_repayments.payment_date', '<=', $end)
            ->selectRaw('COALESCE(loans.branch_id, 0) as branch, SUM(loan_repayments.amount) as value');
    }
}
