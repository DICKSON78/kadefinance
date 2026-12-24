<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Women and men side by side: who uses the services, who is lent to and who pays back.
 * A client is engaged when they did at least one of the ACTIVITIES in the period. Interest posted
 * by the system is not something the client did, so it does not count.
 */
class GenderEngagement
{
    public const GENDERS = ['Female' => 'Women', 'Male' => 'Men'];

    public const ACTIVITIES = [
        'applied' => 'Applied for a loan',
        'repaid' => 'Paid a loan installment',
        'saved' => 'Used a savings account',
        'deposited' => 'Paid into a fixed or recurring deposit',
        'center' => 'Attended a center meeting',
        'vicoba' => 'Contributed at a VICOBA meeting',
    ];

    /** Age groups by their first and last year of age. */
    private const AGES = ['Under 18' => [0, 17], '18 to 24' => [18, 24], '25 to 35' => [25, 35], '36 to 50' => [36, 50], '51 and over' => [51, 200]];

    private const PAID_OUT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    private const OPEN = ['Disbursed', 'Active'];

    public function __construct(public readonly ReportPeriod $period, private readonly ?int $branchId = null) {}

    /** @return array<string, array<string, float|null>> Gender => figures. */
    public function compare(): array
    {
        [$start, $end] = [$this->period->start, $this->period->end];
        $money = fn (Builder $query, string $sum) => $this->byGender($query, "SUM({$sum})");
        $due = fn () => RepaymentSchedule::query()->toBase()->join('loans', 'loans.id', '=', 'repayment_schedules.loan_id')
            ->whereIn('loans.status', self::PAID_OUT)
            ->whereDate('repayment_schedules.due_date', '>=', $start)
            ->whereDate('repayment_schedules.due_date', '<=', $end->min(CarbonImmutable::today()));
        $unpaid = fn () => $this->loans()->whereIn('loans.status', self::OPEN)->join('repayment_schedules', 'repayment_schedules.loan_id', '=', 'loans.id');
        $applied = fn () => $this->between($this->loans(), 'loans.application_date', $start, $end);
        $owed = 'repayment_schedules.principal - repayment_schedules.paid_principal';

        $figures = [
            'registered' => $this->count($this->registered($end)),
            'new' => $this->count($this->between($this->clients(), 'clients.created_at', $start, $end)),
            'engaged' => $this->count($this->engaged($start, $end)),
            'engaged_before' => $this->count($this->engaged($this->period->previousStart, $this->period->previousEnd)),
            'applications' => $this->byGender($applied(), 'COUNT(*)'),
            'decided' => $this->byGender($applied()->where('loans.status', '!=', 'Pending'), 'COUNT(*)'),
            'approved' => $this->byGender($applied()->whereNotIn('loans.status', ['Pending', 'Rejected']), 'COUNT(*)'),
            'loans' => $this->byGender($this->paidOut($start, $end), 'COUNT(*)'),
            'disbursed' => $money($this->paidOut($start, $end), 'loans.disbursed_amount'),
            'disbursed_before' => $money($this->paidOut($this->period->previousStart, $this->period->previousEnd), 'loans.disbursed_amount'),
            'collected' => $money($this->between(LoanRepayment::query()->toBase()->join('loans', 'loans.id', '=', 'loan_repayments.loan_id'), 'loan_repayments.payment_date', $start, $end), 'loan_repayments.amount'),
            'due' => $money($due(), 'repayment_schedules.total'),
            'due_paid' => $money($due(), 'repayment_schedules.paid_total'),
            'borrowers' => $this->byGender($this->loans()->whereIn('loans.status', self::OPEN), 'COUNT(DISTINCT loans.client_id)'),
            'portfolio' => $money($unpaid(), $owed),
            // The whole unpaid principal of a loan is at risk once one installment is late.
            'at_risk' => $money($unpaid()->whereExists(fn (Builder $late) => $late->from('repayment_schedules as late')
                ->whereColumn('late.loan_id', 'loans.id')->where('late.balance', '>', 0)->whereDate('late.due_date', '<', today())), $owed),
            'savers' => $this->byGender($this->savings(), 'COUNT(DISTINCT savings_accounts.client_id)'),
            'savings' => $money($this->savings(), 'savings_accounts.balance'),
            'members' => $this->count($this->groupMembers()),
            'leaders' => $this->count($this->groupMembers(leaders: true)),
        ];

        $rate = fn (float $part, float $whole): ?float => $whole > 0 ? round($part / $whole * 100, 1) : null;

        return collect(['Female', 'Male', ''])->mapWithKeys(function (string $gender) use ($figures, $rate): array {
            $row = array_map(fn (array $values) => (float) ($values[$gender] ?? 0), $figures);

            return [$gender => $row + [
                'engagement_rate' => $rate($row['engaged'], $row['registered']),
                'approval_rate' => $rate($row['approved'], $row['decided']),
                'average_loan' => $row['loans'] > 0 ? round($row['disbursed'] / $row['loans']) : null,
                'collection_rate' => $rate($row['due_paid'], $row['due']),
                'par' => $rate($row['at_risk'], $row['portfolio']),
            ]];
        })->all();
    }

    /** @return array<string, array<string, float>> Clients who did each activity in the period, by gender. */
    public function activities(): array
    {
        return collect(self::ACTIVITIES)->mapWithKeys(fn (string $label, string $activity) => [
            $label => $this->count($this->engaged($this->period->start, $this->period->end, [$activity])),
        ])->all();
    }

    /** @return array{labels: list<string>, Female: list<int>, Male: list<int>} Engaged clients in each of the six months up to the end of the period. */
    public function trend(): array
    {
        $trend = ['labels' => [], 'Female' => [], 'Male' => []];
        foreach (range(5, 0) as $back) {
            $month = $this->period->end->startOfMonth()->subMonths($back);
            $counts = $this->count($this->engaged($month, $month->endOfMonth()));
            $trend['labels'][] = $month->format('M Y');
            $trend['Female'][] = (int) ($counts['Female'] ?? 0);
            $trend['Male'][] = (int) ($counts['Male'] ?? 0);
        }

        return $trend;
    }

    /** @return array<string, array{registered: array<string, float>, engaged: array<string, float>}> */
    public function ages(): array
    {
        $end = $this->period->end;
        $rows = [];
        $spans = array_map(fn (array $ages) => [$end->subYears($ages[1] + 1)->addDay(), $end->subYears($ages[0])], self::AGES);
        foreach ($spans as $label => [$oldest, $youngest]) {
            $rows[$label] = array_map(fn (Builder $query) => $this->count($this->between($query, 'clients.date_of_birth', $oldest, $youngest)), $this->registeredAndEngaged());
        }
        $rows['Age not recorded'] = array_map(fn (Builder $query) => $this->count($query->whereNull('clients.date_of_birth')), $this->registeredAndEngaged());

        return array_filter($rows, fn (array $row) => array_sum($row['registered']) > 0);
    }

    /** @return Collection<string, array{registered: array<string, float>, engaged: array<string, float>}> */
    public function branches(): Collection
    {
        $counts = array_map(fn (Builder $query) => $query->leftJoin('branches', 'branches.id', '=', 'clients.branch_id')
            ->selectRaw("COALESCE(branches.name, 'No branch') as branch, clients.gender as gender, COUNT(*) as value")
            ->groupBy('branches.id', 'branches.name', 'clients.gender')->get(), $this->registeredAndEngaged());

        return $counts['registered']->pluck('branch')->unique()->sort()->mapWithKeys(fn (string $branch) => [
            $branch => array_map(fn (Collection $rows) => $this->tidy($rows->where('branch', $branch)), $counts),
        ]);
    }

    /** @return Collection<string, array<string, float>> Money lent in the period: product => gender => amount. */
    public function products(): Collection
    {
        return $this->withClients($this->paidOut($this->period->start, $this->period->end))
            ->join('loan_products', 'loan_products.id', '=', 'loans.product_id')
            ->selectRaw('loan_products.name as product, clients.gender as gender, SUM(loans.disbursed_amount) as value')
            ->groupBy('loan_products.name', 'clients.gender')->get()
            ->groupBy('product')->map(fn (Collection $rows) => $this->tidy($rows))
            ->sortByDesc(fn (array $row) => array_sum($row));
    }

    /** Loans to a whole group belong to no gender, so they are left out and only mentioned. */
    public function groupLoans(): float
    {
        $query = Loan::query()->toBase()->where('client_type', 'group')->whereIn('status', self::PAID_OUT)
            ->when($this->branchId, fn (Builder $query) => $query->where('branch_id', $this->branchId));

        return (float) $this->between($query, 'disbursement_date', $this->period->start, $this->period->end)->sum('disbursed_amount');
    }

    /** @return array{registered: Builder, engaged: Builder} */
    private function registeredAndEngaged(): array
    {
        return ['registered' => $this->registered($this->period->end), 'engaged' => $this->engaged($this->period->start, $this->period->end)];
    }

    private function clients(): Builder
    {
        return Client::query()->toBase()->when($this->branchId, fn (Builder $query) => $query->where('clients.branch_id', $this->branchId));
    }

    private function registered(CarbonImmutable $end): Builder
    {
        return $this->clients()->whereDate('clients.created_at', '<=', $end);
    }

    /** @param  list<string>|null  $only  Activities that count; all of them when null. */
    private function engaged(CarbonImmutable $start, CarbonImmutable $end, ?array $only = null): Builder
    {
        $did = [
            'applied' => fn (Builder $query) => $this->between($query->from('loans')->whereColumn('loans.client_id', 'clients.id')->where('loans.client_type', '!=', 'group'), 'loans.application_date', $start, $end),
            'repaid' => fn (Builder $query) => $this->between($query->from('loan_repayments')->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
                ->whereColumn('loans.client_id', 'clients.id')->where('loans.client_type', '!=', 'group')->whereNull('loan_repayments.reversed_at'), 'loan_repayments.payment_date', $start, $end),
            'saved' => fn (Builder $query) => $this->between($query->from('savings_transactions')->join('savings_accounts', 'savings_accounts.id', '=', 'savings_transactions.savings_account_id')
                ->whereColumn('savings_accounts.client_id', 'clients.id')->whereIn('savings_transactions.type', ['Deposit', 'Withdrawal', 'Transfer_Out']), 'savings_transactions.created_at', $start, $end),
            'deposited' => fn (Builder $query) => $query->from('clients as depositor')->whereColumn('depositor.id', 'clients.id')->where(fn (Builder $either) => $either
                ->whereExists(fn (Builder $fixed) => $this->between($fixed->from('fixed_deposits')->whereColumn('fixed_deposits.client_id', 'depositor.id')->whereNull('fixed_deposits.renewed_from_id'), 'fixed_deposits.start_date', $start, $end))
                ->orWhereExists(fn (Builder $recurring) => $this->between($recurring->from('recurring_deposit_installments')
                    ->join('recurring_deposits', 'recurring_deposits.id', '=', 'recurring_deposit_installments.recurring_deposit_id')
                    ->whereColumn('recurring_deposits.client_id', 'depositor.id'), 'recurring_deposit_installments.paid_date', $start, $end))),
            'center' => fn (Builder $query) => $this->between($query->from('center_meeting_attendance')->join('center_meetings', 'center_meetings.id', '=', 'center_meeting_attendance.meeting_id')
                ->whereColumn('center_meeting_attendance.client_id', 'clients.id')->where('center_meeting_attendance.present', true), 'center_meetings.meeting_date', $start, $end),
            'vicoba' => fn (Builder $query) => $this->between($query->from('vicoba_meeting_items')->join('vicoba_meetings', 'vicoba_meetings.id', '=', 'vicoba_meeting_items.meeting_id')
                ->whereColumn('vicoba_meeting_items.client_id', 'clients.id')
                ->whereRaw('vicoba_meeting_items.share_amount + vicoba_meeting_items.social_fund + vicoba_meeting_items.loan_repayment > 0'), 'vicoba_meetings.meeting_date', $start, $end),
        ];

        return $this->registered($end)->where(function (Builder $query) use ($did, $only): void {
            foreach ($only ?? array_keys($did) as $activity) {
                $query->orWhereExists($did[$activity]);
            }
        });
    }

    private function groupMembers(bool $leaders = false): Builder
    {
        return $this->clients()->whereExists(fn (Builder $query) => $query->from('group_members')
            ->whereColumn('group_members.client_id', 'clients.id')->where('group_members.is_active', true)
            ->when($leaders, fn (Builder $query) => $query->whereIn('group_members.role', [...GroupReadiness::LEADERS, 'Chairman'])));
    }

    private function loans(): Builder
    {
        return Loan::query()->toBase();
    }

    private function paidOut(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $this->between($this->loans()->whereIn('loans.status', self::PAID_OUT), 'loans.disbursement_date', $start, $end);
    }

    private function savings(): Builder
    {
        return SavingsAccount::query()->toBase()->where('savings_accounts.status', 'Active');
    }

    private function between(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return $query->whereDate($column, '>=', $start->toDateString())->whereDate($column, '<=', $end->toDateString());
    }

    /** Adds the client behind a loan or savings account. Loans to a whole group are left out. */
    private function withClients(Builder $query): Builder
    {
        $savings = $query->from === 'savings_accounts';

        return $query->join('clients', 'clients.id', '=', $savings ? 'savings_accounts.client_id' : 'loans.client_id')
            ->when(! $savings, fn (Builder $query) => $query->where('loans.client_type', '!=', 'group'))
            ->when($this->branchId, fn (Builder $query) => $query->where('clients.branch_id', $this->branchId));
    }

    /** @return array<string, float> */
    private function byGender(Builder $query, string $value): array
    {
        return $this->tidy($this->withClients($query)->selectRaw("clients.gender as gender, {$value} as value")->groupBy('clients.gender')->get());
    }

    /** @return array<string, float> */
    private function count(Builder $clients): array
    {
        return $this->tidy($clients->selectRaw('clients.gender as gender, COUNT(*) as value')->groupBy('clients.gender')->get());
    }

    /** @return array<string, float> Female, Male, and an empty key for anything else that was recorded. */
    private function tidy(Collection $rows): array
    {
        $totals = ['Female' => 0.0, 'Male' => 0.0, '' => 0.0];
        foreach ($rows as $row) {
            $gender = ucfirst(strtolower(trim((string) $row->gender)));
            $totals[isset(self::GENDERS[$gender]) ? $gender : ''] += (float) $row->value;
        }

        return $totals;
    }
}
