<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanClassChange;
use App\Models\ProvisioningRule;
use App\Support\Provisioning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The class of risk of each loan: by its days late in the ranges of the institution, and written
 * down each time it changes. Everything that classes loans asks here, so all figures agree.
 *
 * @phpstan-type Band array{id?: int|null, classification: string, min: int, max: int|null, rate: float}
 */
class LoanClasses
{
    /** All loans of a client take the class of the worst one. */
    public const PER_CLIENT = 'loan_class_per_client';

    /** @var array<int, array{bands: list<Band>, perClient: bool}> */
    private array $known = [];

    public function __construct(private readonly LoanBook $book) {}

    /** @return list<Band> */
    public function bands(?int $institutionId): array
    {
        return $this->ways($institutionId)['bands'];
    }

    public function perClient(?int $institutionId): bool
    {
        return $this->ways($institutionId)['perClient'];
    }

    /** The class a loan takes when its terms are changed because the client cannot pay. */
    public function afterNewTerms(Loan $loan): string
    {
        $bands = $this->bands($loan->institution_id);

        return $bands[Provisioning::nonPerformingFrom($bands)]['classification'];
    }

    /**
     * The place in the ranges of every loan of a portfolio.
     *
     * @param  Collection<int, array{loan: Loan, principal: float, days: int}>  $positions
     * @param  list<Band>  $bands
     * @return array<int, int> Loan id => place in the ranges.
     */
    public function place(Collection $positions, array $bands, \DateTimeInterface|string $date, bool $perClient): array
    {
        $places = $positions->mapWithKeys(fn (array $row) => [$row['loan']->id => $this->find($bands, $row['days'], $this->isWatched($row['loan'], $date))])->all();

        if ($perClient) {
            foreach ($positions->whereNotNull('loan.client_id')->groupBy('loan.client_id') as $rows) {
                $worst = $rows->max(fn (array $row) => $places[$row['loan']->id]);
                foreach ($rows as $row) {
                    $places[$row['loan']->id] = $worst;
                }
            }
        }

        return $places;
    }

    /** A loan whose terms were changed because of trouble, and not yet proved since. */
    public function isWatched(Loan $loan, \DateTimeInterface|string $date): bool
    {
        return $loan->inRestructureWatch() && (! $loan->restructured_at || $loan->restructured_at->lte(CarbonImmutable::parse($date)->endOfDay()));
    }

    /**
     * The class of one running loan today, for the work of the night.
     *
     * @return array{class: string, reason: string}
     */
    public function of(Loan $loan, int $days, \DateTimeInterface $asOf): array
    {
        $bands = $this->bands($loan->institution_id);
        $byDays = $this->find($bands, $days, false);
        $own = $this->find($bands, $days, $loan->inRestructureWatch());
        $worst = $own;

        if ($loan->client_id && $this->perClient($loan->institution_id)) {
            $others = Loan::withoutGlobalScopes()->where('institution_id', $loan->institution_id)->where('client_id', $loan->client_id)
                ->whereKeyNot($loan->id)->whereIn('status', ['Disbursed', 'Active'])->get();
            foreach ($others as $other) {
                $worst = max($worst, $this->find($bands, $other->daysOverdue($asOf), $other->inRestructureWatch()));
            }
        }

        return ['class' => $bands[$worst]['classification'], 'reason' => match (true) {
            $worst > $own => 'Another loan of the client',
            $own > $byDays => 'Watched since the terms changed',
            default => $days > 0 ? 'Days late' : 'Nothing late',
        }];
    }

    /** From 0, the best. A name that is no longer in use is placed by the days it once stood for. */
    public function rank(?int $institutionId, ?string $class): int
    {
        $bands = $this->bands($institutionId);
        $place = array_search($class, array_column($bands, 'classification'), true);
        if ($place !== false || $class === null) {
            return (int) $place;
        }
        $once = ProvisioningRule::withoutGlobalScopes()->where('institution_id', $institutionId)->where('name', $class)->latest('id')->first();

        return $once ? $this->find($bands, (int) $once->min_par_days, false) : 0;
    }

    /** Called by the loan itself whenever its class is saved. */
    public function note(Loan $loan, ?string $from): void
    {
        LoanClassChange::create([
            'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'from_class' => $from, 'to_class' => $loan->classification,
            'is_worse' => $this->rank($loan->institution_id, $loan->classification) > $this->rank($loan->institution_id, $from), 'days_late' => (int) $loan->days_overdue, 'principal' => $loan->outstandingPrincipal,
            'reason' => match (true) {
                $loan->classReason !== null => $loan->classReason,
                $loan->wasChanged('is_restructured') && ! $loan->is_restructured => 'New terms taken back',
                $loan->wasChanged(['is_restructured', 'restructured_at', 'restructure_count']) => 'New terms',
                default => 'Changed',
            },
            'changed_on' => $loan->classedOn ?? today()->toDateString(), 'created_by' => Auth::id(),
        ]);
    }

    /**
     * How the principal moved between two days: from each class to each class, paid, written off or lent since.
     *
     * @return array{classes: list<string>, nonPerformingFrom: int, start: float, end: float, new: list<float>, rows: list<array{class: string, loans: int, start: float, to: list<float>, stayed: list<int>, paid: float, off: float}>, worse: array{loans: int, amount: float}, better: array{loans: int, amount: float}, badStart: float, badEnd: float}
     */
    public function moves(Institution $institution, string $from, string $to): array
    {
        $bands = $this->bands($institution->id);
        $perClient = $this->perClient($institution->id);
        $first = $this->book->at($from);
        $last = $this->book->at($to);
        $places = [$this->place($first, $bands, $from, $perClient), $this->place($last, $bands, $to, $perClient)];
        $lastById = $last->keyBy('loan.id');
        $zeros = array_fill(0, count($bands), 0.0);
        $bad = Provisioning::nonPerformingFrom($bands);

        $rows = array_map(fn (array $band): array => ['class' => $band['classification'], 'loans' => 0, 'start' => 0.0, 'to' => $zeros, 'stayed' => array_fill(0, count($bands), 0), 'paid' => 0.0, 'off' => 0.0], $bands);
        $worse = $better = ['loans' => 0, 'amount' => 0.0];
        $badStart = 0.0;
        foreach ($first as $position) {
            $loan = $position['loan'];
            $was = $places[0][$loan->id];
            $rows[$was]['loans']++;
            $rows[$was]['start'] += $position['principal'];
            $badStart += $was >= $bad ? $position['principal'] : 0;

            $now = $lastById->get($loan->id);
            $left = 0.0;
            if ($now) {
                $is = $places[1][$loan->id];
                $left = min($position['principal'], $now['principal']);
                $rows[$was]['to'][$is] += $left;
                $rows[$was]['stayed'][$is]++;
                if ($is !== $was) {
                    $is > $was ? $worse['loans']++ : $better['loans']++;
                    $is > $was ? $worse['amount'] += $left : $better['amount'] += $left;
                }
            }
            $isOff = ! $now && $loan->written_off_at?->lte(CarbonImmutable::parse($to)->endOfDay());
            $rows[$was][$isOff ? 'off' : 'paid'] += $position['principal'] - $left;
        }

        // Loans paid out since, and further parts paid out on loans that were already running.
        $new = $zeros;
        $before = $first->keyBy('loan.id');
        $badEnd = 0.0;
        foreach ($last as $position) {
            $is = $places[1][$position['loan']->id];
            $new[$is] += max(0, $position['principal'] - ($before->get($position['loan']->id)['principal'] ?? 0));
            $badEnd += $is >= $bad ? $position['principal'] : 0;
        }

        return [
            'classes' => array_column($bands, 'classification'), 'nonPerformingFrom' => $bad, 'start' => (float) $first->sum('principal'), 'end' => (float) $last->sum('principal'),
            'new' => $new, 'rows' => $rows, 'worse' => $worse, 'better' => $better, 'badStart' => $badStart, 'badEnd' => $badEnd,
        ];
    }

    /**
     * What is wrong with ranges somebody wants to use. Each starts where the one before ends, so only
     * the first days are asked for and no day can be left out or counted twice.
     *
     * @param  list<array{name: string, from: int|string, rate: float|string}>  $rows
     */
    public function problem(array $rows, ?string $tier): ?string
    {
        if ((int) $rows[0]['from'] !== 0) {
            return 'The first range has to start at day 0.';
        }
        if (count(array_unique(array_map(fn (array $row) => mb_strtolower(trim($row['name'])), $rows))) < count($rows)) {
            return 'Two ranges have the same name.';
        }
        foreach (array_slice($rows, 1) as $index => $row) {
            if ((int) $row['from'] <= (int) $rows[$index]['from']) {
                return "{$row['name']} has to start later than {$rows[$index]['name']}.";
            }
            if ((float) $row['rate'] < (float) $rows[$index]['rate']) {
                return "{$row['name']} is later than {$rows[$index]['name']}, so it cannot have a lower percentage.";
            }
        }

        $own = $this->asBands($rows);
        $lowest = Provisioning::schedule($tier);
        foreach (collect([...$own, ...$lowest])->pluck('min')->unique()->sort() as $day) {
            $needed = Provisioning::bandFor($lowest, $day)['rate'];
            if (round(Provisioning::bandFor($own, $day)['rate'] - $needed, 6) < 0) {
                return 'A loan that is '.$day.' days late needs at least '.round($needed * 100, 2).'%. That is the lowest the regulator allows.';
            }
        }

        $start = $lowest[Provisioning::nonPerformingFrom($lowest)]['min'];
        $bad = $own[Provisioning::nonPerformingFrom($own)];

        return $bad['min'] > $start ? "{$bad['classification']} counts as non-performing, so it has to start by day {$start}." : null;
    }

    /**
     * Ranges that changed are kept beside the new ones, because provisions already posted point at them.
     *
     * @param  list<array{name: string, from: int|string, rate: float|string, description?: string|null}>  $rows
     */
    public function save(Institution $institution, array $rows, bool $perClient): void
    {
        DB::transaction(function () use ($institution, $rows, $perClient): void {
            $current = ProvisioningRule::where('institution_id', $institution->id)->where('is_active', true)->lockForUpdate()->get();
            $kept = [];
            foreach ($this->asBands($rows) as $index => $band) {
                $values = ['name' => trim($band['classification']), 'min_par_days' => $band['min'], 'max_par_days' => $band['max'], 'provision_percentage' => round($band['rate'] * 100, 2)];
                $rule = $current->first(fn (ProvisioningRule $rule) => $rule->name === $values['name'] && (int) $rule->min_par_days === $values['min_par_days']
                    && ($rule->max_par_days === null ? null : (int) $rule->max_par_days) === $values['max_par_days'] && round((float) $rule->provision_percentage, 2) === $values['provision_percentage']);
                $description = $rows[$index]['description'] ?? null;
                $rule ? $rule->update(['description' => $description])
                    : $rule = ProvisioningRule::create([...$values, 'description' => $description, 'is_active' => true, 'institution_id' => $institution->id, 'created_by' => Auth::id()]);
                $kept[] = $rule->id;
            }
            $current->whereNotIn('id', $kept)->each(fn (ProvisioningRule $rule) => $rule->update(['is_active' => false]));

            InstitutionSetting::setValue($institution->id, self::PER_CLIENT, $perClient ? '1' : '0');
            AuditLog::record('UPDATE', $institution, 'PROVISION', 'Late-day ranges: '.collect($rows)->map(fn (array $row) => trim($row['name']).' from day '.(int) $row['from'].' at '.(float) $row['rate'].'%')->implode(', ').'. '.($perClient ? 'All loans of a client take the worst class.' : 'Each loan has its own class.'));
        });
        unset($this->known[$institution->id]);
    }

    /**
     * @param  list<array{name: string, from: int|string, rate: float|string}>  $rows
     * @return list<Band>
     */
    private function asBands(array $rows): array
    {
        return array_map(fn (array $row, int $index): array => [
            'classification' => $row['name'], 'min' => (int) $row['from'], 'max' => isset($rows[$index + 1]) ? (int) $rows[$index + 1]['from'] - 1 : null, 'rate' => (float) $row['rate'] / 100,
        ], $rows, array_keys($rows));
    }

    /** @param  list<Band>  $bands */
    private function find(array $bands, int $days, bool $watched): int
    {
        $band = Provisioning::bandFor($bands, $days, $watched);

        // Days that no range covers belong to the last one rather than to none.
        return $band ? (int) array_search($band, $bands, true) : array_key_last($bands);
    }

    /** @return array{bands: list<Band>, perClient: bool} */
    private function ways(?int $institutionId): array
    {
        return $this->known[(int) $institutionId] ??= [
            'bands' => Provisioning::rulesFor(
                $institutionId ? ProvisioningRule::withoutGlobalScopes()->where('institution_id', $institutionId)->where('is_active', true)->get() : [],
                $institutionId ? Institution::withoutGlobalScopes()->whereKey($institutionId)->value('mfi_tier') : null,
            ),
            'perClient' => $institutionId && InstitutionSetting::getValue($institutionId, self::PER_CLIENT) === '1',
        ];
    }
}
