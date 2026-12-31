<?php

namespace App\Services;

use App\Models\Client;
use App\Models\DecisionRule;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Support\LoanPeriods;
use Illuminate\Support\Collection;

/** The institution's own rules for lending: what is looked at, and what follows. */
class DecisionRules
{
    public const SETTING = 'decision_settings';

    /** Everything a rule can look at. */
    public const FIELDS = [
        'amount' => 'Amount asked for (TZS)', 'tenor' => 'Installments', 'age' => 'Age in years', 'age_at_end' => 'Age when the loan ends', 'income' => 'Income in a month (TZS)', 'share' => 'Installments, % of what is left each month',
        'guarantors' => 'Number of guarantors', 'cover' => 'Collateral, % of the loan', 'savings' => 'Savings with us (TZS)', 'months' => 'Months as a client', 'finished' => 'Loans repaid before', 'running' => 'Other loans running',
        'days_late' => 'Days late now, on any loan', 'pep' => 'Holds a public office (1 is yes)', 'score' => 'Our score', 'bureau_score' => 'Bureau: score', 'bureau_loans' => 'Bureau: open loans', 'bureau_debt' => 'Bureau: owed in all (TZS)',
        'bureau_late' => 'Bureau: late (TZS)', 'bureau_days' => 'Bureau: most days late', 'bureau_defaults' => 'Bureau: loans never repaid',
    ];

    /** Days until a client is checked again, by risk; the score is built from the points of each part. */
    private const START = ['needs_check' => false, 'check_days' => ['Low' => 730, 'Medium' => 365, 'High' => 180], 'weights' => CreditScoringService::WEIGHTS];

    /** @return array{needs_check: bool, check_days: array<string, int>, weights: array<string, int>} */
    public static function settings(int $institutionId): array
    {
        $own = json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [];

        return ['needs_check' => (bool) ($own['needs_check'] ?? false), 'check_days' => [...self::START['check_days'], ...($own['check_days'] ?? [])], 'weights' => [...self::START['weights'], ...array_intersect_key($own['weights'] ?? [], self::START['weights'])]];
    }

    /** @param  array<string, mixed>  $settings */
    public function save(Institution $institution, array $settings): void
    {
        InstitutionSetting::setValue($institution->id, self::SETTING, json_encode([...self::settings($institution->id), ...$settings]));
    }

    /** @return array{refuse: list<string>, refer: list<string>, note: list<string>} What the rules say about a loan of this size. */
    public function about(Loan $loan, float $amount): array
    {
        $said = ['refuse' => [], 'refer' => [], 'note' => []];
        $rules = $this->rules($loan)->where('outcome', '!=', 'points');
        if ($rules->isNotEmpty()) {
            $facts = $this->facts($loan->client, $loan, $amount, $rules->pluck('field')->all());
            foreach ($rules->filter(fn (DecisionRule $rule) => $this->holds($rule, $facts[$rule->field])) as $rule) {
                $said[$rule->outcome][] = rtrim($rule->name, '. ').'.';
            }
        }

        return $said;
    }

    /** @return list<array{name: string, asks: string, found: string, result: string}> Every rule that was looked at, what was found, and what followed. */
    public function ledger(Loan $loan, float $amount): array
    {
        $rules = $this->rules($loan);
        $facts = $this->facts($loan->client, $loan, $amount, $rules->pluck('field')->all());
        $number = fn (float $value): string => rtrim(rtrim(number_format($value, 2), '0'), '.');

        return $rules->map(fn (DecisionRule $rule): array => [
            'name' => $rule->name,
            'asks' => self::FIELDS[$rule->field].' '.DecisionRule::TESTS[$rule->test].($rule->test === 'unknown' ? '' : ' '.$number((float) $rule->value)),
            'found' => $facts[$rule->field] === null ? 'Not known' : $number($facts[$rule->field]),
            'result' => match (true) {
                ! $this->holds($rule, $facts[$rule->field]) => 'Did not apply',
                $rule->outcome === 'points' => 'Score '.($rule->points > 0 ? '+' : '').$rule->points,
                default => DecisionRule::OUTCOMES[$rule->outcome],
            },
        ])->all();
    }

    /** @return list<array{name: string, points: int}> Points that rules add to a score, or take away. */
    public function points(Client $client, ?Loan $loan): array
    {
        $rules = $this->rules($loan, (int) $client->institution_id)->where('outcome', 'points')->where('field', '!=', 'score');
        if ($rules->isEmpty()) {
            return [];
        }
        $facts = $this->facts($client, $loan, (float) $loan?->applied_amount, $rules->pluck('field')->all());

        return $rules->filter(fn (DecisionRule $rule) => $this->holds($rule, $facts[$rule->field]))->map(fn (DecisionRule $rule) => ['name' => $rule->name, 'points' => $rule->points])->values()->all();
    }

    /** @return Collection<int, DecisionRule> */
    private function rules(?Loan $loan, ?int $institutionId = null): Collection
    {
        return DecisionRule::withoutGlobalScopes()->where('institution_id', $loan->institution_id ?? $institutionId)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('product_id')->when($loan, fn ($own) => $own->orWhere('product_id', $loan->product_id)))->orderBy('id')->get();
    }

    private function holds(DecisionRule $rule, ?float $fact): bool
    {
        if ($rule->test === 'unknown' || $fact === null) {
            // What is not known proves nothing, unless that itself is the rule.
            return $rule->test === 'unknown' && $fact === null;
        }

        return match ($rule->test) {
            'lt' => $fact < $rule->value,
            'lte' => $fact <= $rule->value,
            'gt' => $fact > $rule->value,
            'gte' => $fact >= $rule->value,
            default => $fact === (float) $rule->value,
        };
    }

    /**
     * @param  list<string>  $fields  Only these are worked out.
     * @return array<string, float|null> Null for what is not known.
     */
    private function facts(Client $client, ?Loan $loan, float $amount, array $fields): array
    {
        $number = fn (mixed $value): ?float => $value === null ? null : (float) $value;
        $born = $client->date_of_birth;
        $others = $client->loans()->withoutGlobalScopes()->when($loan, fn ($query) => $query->whereKeyNot($loan->id))->whereIn('status', ['Disbursed', 'Active']);
        $bureau = array_filter($fields, fn (string $field) => str_starts_with($field, 'bureau_')) ? $client->bureauReports()->first() : null;

        return collect($fields)->unique()->mapWithKeys(fn (string $field) => [$field => match ($field) {
            'amount' => $loan ? $amount : null,
            'tenor' => $number($loan?->tenor),
            'age' => $born ? (float) $born->age : null,
            'age_at_end' => $born && $loan ? (float) (int) $born->diffInYears(LoanPeriods::add(($loan->disbursement_date ?? today())->copy(), (int) $loan->tenor, $loan->tenor_unit)) : null,
            'income' => $number($loan?->monthly_income ?? $client->monthly_income),
            'share' => $loan?->installmentShare(),
            'guarantors' => $loan ? (float) count(array_filter([$loan->guarantor1_id, $loan->guarantor2_id])) : null,
            'cover' => $loan && $amount > 0 ? round(app(CollateralCover::class)->cover($loan) / $amount * 100, 2) : null,
            'savings' => (float) $client->savingsAccounts()->where('status', 'Active')->sum('balance'),
            'months' => (float) (int) $client->created_at?->diffInMonths(now()),
            'finished' => (float) $client->loans()->withoutGlobalScopes()->where('status', 'Paid')->count(),
            'running' => (float) (clone $others)->count(),
            'days_late' => (float) (clone $others)->get()->max(fn (Loan $one) => $one->daysOverdue()),
            'pep' => $client->is_pep ? 1.0 : 0.0,
            'score' => (float) app(CreditScoringService::class)->assess($client, $loan)['score'],
            'bureau_score' => $number($bureau?->score),
            'bureau_loans' => $number($bureau?->open_loans),
            'bureau_debt' => $number($bureau?->total_debt),
            'bureau_late' => $number($bureau?->late_amount),
            'bureau_days' => $number($bureau?->worst_days_late),
            'bureau_defaults' => $number($bureau?->defaults),
            default => null,
        }])->all();
    }
}
