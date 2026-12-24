<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Support\Locations;
use App\Support\ReportPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Clients, loans and savings by where the client lives: one row per region, or per district, ward or
 * street once a place is opened. Loans to a whole group have no single address and are left out.
 */
class AreaAnalysis
{
    private const PAID_OUT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    private const OPEN = ['Disbursed', 'Active'];

    /** The level the rows are at. */
    public readonly string $level;

    /** @param  array<string, Model>  $inside  The places opened so far: region, then district, then ward. */
    public function __construct(private readonly ReportPeriod $period, private readonly array $inside = [], private readonly ?int $branchId = null)
    {
        $this->level = array_keys(Locations::LEVELS)[count($inside)];
    }

    /** @return Collection<int, array<string, mixed>> The place with most clients first; clients with no place recorded last. */
    public function rows(): Collection
    {
        $unpaid = fn () => $this->loans()->whereIn('loans.status', self::OPEN)->join('repayment_schedules', 'repayment_schedules.loan_id', '=', 'loans.id');
        $owed = 'SUM(repayment_schedules.principal - repayment_schedules.paid_principal)';
        $lent = fn () => $this->during($this->loans()->whereIn('loans.status', self::PAID_OUT), 'loans.disbursement_date');

        $figures = [
            'clients' => $this->byArea($this->clients(), 'COUNT(*)'),
            'women' => $this->byArea($this->clients()->where('clients.gender', 'Female'), 'COUNT(*)'),
            'men' => $this->byArea($this->clients()->where('clients.gender', 'Male'), 'COUNT(*)'),
            'new' => $this->byArea($this->during($this->clients(), 'clients.created_at'), 'COUNT(*)'),
            'loans' => $this->byArea($lent(), 'COUNT(*)'),
            'disbursed' => $this->byArea($lent(), 'SUM(loans.disbursed_amount)'),
            'collected' => $this->byArea($this->during($this->withClients(LoanRepayment::query()->toBase()->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
                ->where('loans.client_type', '!=', 'group'), 'loans.client_id'), 'loan_repayments.payment_date'), 'SUM(loan_repayments.amount)'),
            'borrowers' => $this->byArea($this->loans()->whereIn('loans.status', self::OPEN), 'COUNT(DISTINCT loans.client_id)'),
            'portfolio' => $this->byArea($unpaid(), $owed),
            // The whole unpaid principal of a loan is at risk once one installment is late.
            'at_risk' => $this->byArea($unpaid()->whereExists(fn (Builder $late) => $late->from('repayment_schedules as late')
                ->whereColumn('late.loan_id', 'loans.id')->where('late.balance', '>', 0)->whereDate('late.due_date', '<', today())), $owed),
            'savings' => $this->byArea($this->withClients(SavingsAccount::query()->toBase()->where('savings_accounts.status', 'Active'), 'savings_accounts.client_id'), 'SUM(savings_accounts.balance)'),
        ];

        $ids = collect($figures)->flatMap(fn (array $values) => array_keys($values))->unique();
        $names = Locations::LEVELS[$this->level]['model']::whereIn('id', $ids->filter())->pluck('name', 'id');

        return $ids->map(fn (int|string $id) => $this->rated([
            'id' => $id ?: null,
            'name' => $id ? $names[$id] : 'Not recorded',
            ...array_map(fn (array $values) => $values[$id] ?? 0.0, $figures),
        ]))->sortBy([fn (array $a, array $b) => ($a['id'] === null) <=> ($b['id'] === null), ['clients', 'desc'], ['name', 'asc']])->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function total(Collection $rows): array
    {
        $figures = ['clients', 'women', 'men', 'new', 'loans', 'disbursed', 'collected', 'borrowers', 'portfolio', 'at_risk', 'savings'];

        return $this->rated(collect($figures)->mapWithKeys(fn (string $figure) => [$figure => (float) $rows->sum($figure)])->all());
    }

    /** @return array<int|string, float> Institutions registered in each place, for the platform owner. */
    public function institutions(): array
    {
        return $this->tidy($this->here(Institution::query()->toBase(), 'institutions')
            ->selectRaw("institutions.{$this->level}_id as area, COUNT(*) as value")->groupBy("institutions.{$this->level}_id")->get());
    }

    /** @param  array<string, mixed>  $row */
    private function rated(array $row): array
    {
        return [...$row, 'par' => $row['portfolio'] > 0 ? round($row['at_risk'] / $row['portfolio'] * 100, 1) : null];
    }

    private function clients(): Builder
    {
        return $this->narrowed(Client::query()->toBase()->whereDate('clients.created_at', '<=', $this->period->end->toDateString()));
    }

    private function loans(): Builder
    {
        return $this->withClients(Loan::query()->toBase()->where('loans.client_type', '!=', 'group'), 'loans.client_id');
    }

    private function withClients(Builder $query, string $key): Builder
    {
        return $this->narrowed($query->join('clients', 'clients.id', '=', $key));
    }

    /** Only the clients of the opened place and the chosen branch. */
    private function narrowed(Builder $query): Builder
    {
        return $this->here($query, 'clients')->when($this->branchId, fn (Builder $query) => $query->where('clients.branch_id', $this->branchId));
    }

    private function here(Builder $query, string $table): Builder
    {
        foreach ($this->inside as $level => $place) {
            $query->where("{$table}.{$level}_id", $place->getKey());
        }

        return $query;
    }

    private function during(Builder $query, string $column): Builder
    {
        return $query->whereDate($column, '>=', $this->period->start->toDateString())->whereDate($column, '<=', $this->period->end->toDateString());
    }

    /** @return array<int|string, float> */
    private function byArea(Builder $query, string $value): array
    {
        return $this->tidy($query->selectRaw("clients.{$this->level}_id as area, {$value} as value")->groupBy("clients.{$this->level}_id")->get());
    }

    /** @return array<int|string, float> Place id => value, with 0 for "not recorded". */
    private function tidy(Collection $rows): array
    {
        return $rows->mapWithKeys(fn (object $row) => [(int) $row->area => (float) $row->value])->all();
    }
}
