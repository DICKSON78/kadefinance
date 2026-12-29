<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Collection as FollowUp;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\OfficerTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Tasks, talks, the way of leads and the targets of officers. */
class Crm
{
    /** Finishes a task. What came of it goes to the story of the client or the lead, and the next step can be set at once. */
    public function finish(CrmTask $task, string $result, ?string $nextOn, int $userId): ?CrmTask
    {
        return DB::transaction(function () use ($task, $result, $nextOn, $userId): ?CrmTask {
            $task = CrmTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            if ($task->done_at) {
                throw new \DomainException('This task is already done.');
            }
            $task->update(['done_at' => now(), 'done_by' => $userId]);
            $task->refresh();
            if ($task->client_id) {
                CrmContact::create(['institution_id' => $task->institution_id, 'client_id' => $task->client_id, 'crm_task_id' => $task->id, 'kind' => $task->kind, 'note' => $task->title.': '.$result, 'happened_at' => now(), 'created_by' => $userId]);
            } elseif ($task->lead_id) {
                $task->lead->notes()->create(['note' => $task->title.': '.$result, 'created_by' => $userId]);
            }

            return $nextOn ? CrmTask::create($task->only(['institution_id', 'client_id', 'lead_id', 'kind', 'title', 'assigned_to']) + ['due_on' => $nextOn, 'created_by' => $userId]) : null;
        });
    }

    /** Moves an open lead to another stage. */
    public function move(Lead $lead, LeadStage $stage): void
    {
        if (! $lead->isOpen()) {
            throw new \DomainException('This lead is closed.');
        }
        $first = LeadStage::of((int) $lead->institution_id)->first();
        $lead->update(['lead_stage_id' => $stage->id, 'stage_since' => now(), 'status' => $stage->is($first) ? 'New' : 'Talking']);
        AuditLog::record('MOVE', $lead, $lead->phone, $lead->full_name.' is now at '.$stage->name);
    }

    /**
     * Open leads by stage, and what became of the others this month.
     *
     * @return array{stages: Collection<int, array{stage: LeadStage, leads: Collection<int, Lead>, amount: float, expected: float}>, applied: Collection<int, Loan>, approved: Collection<int, Loan>}
     */
    public function board(int $institutionId, ?int $userId = null): array
    {
        $stages = LeadStage::of($institutionId);
        $leads = Lead::open()->with(['product', 'officer'])->when($userId, fn ($query) => $query->where('assigned_to', $userId))->orderByRaw('follow_up_on is null')->orderBy('follow_up_on')->latest('id')->get()->groupBy(fn (Lead $lead) => $lead->lead_stage_id ?? $stages->first()->id);
        $loans = Loan::with('client')->whereIn('status', ['Pending', 'Approved'])->when($userId, fn ($query) => $query->where('loan_officer_id', $userId))->latest('id')->get();

        return [
            'stages' => $stages->toBase()->map(function (LeadStage $stage) use ($leads): array {
                $here = $leads->get($stage->id, collect());
                $amount = (float) $here->sum('amount');

                return ['stage' => $stage, 'leads' => $here, 'amount' => $amount, 'expected' => round($amount * $stage->chance / 100)];
            }),
            'applied' => $loans->where('status', 'Pending')->values(), 'approved' => $loans->where('status', 'Approved')->values(),
        ];
    }

    /**
     * What each officer reached in a month, beside the target.
     *
     * @return Collection<int, array{user: User, target: OfficerTarget|null, reached: array{clients: int, loans: int, lent: float, collected: float}, part: float|null}>
     */
    public function targets(int $institutionId, CarbonImmutable $month, ?int $userId = null): Collection
    {
        [$start, $end] = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
        $targets = OfficerTarget::where('institution_id', $institutionId)->whereDate('month', $start)->get()->keyBy('user_id');
        $clients = Client::whereDate('created_at', '>=', $start)->whereDate('created_at', '<=', $end)->whereNotNull('registered_by')->selectRaw('registered_by as id, count(*) as total')->groupBy('registered_by')->pluck('total', 'id');
        $loans = Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereDate('disbursement_date', '>=', $start)->whereDate('disbursement_date', '<=', $end)->whereNotNull('loan_officer_id')->toBase()->selectRaw('loan_officer_id as id, count(*) as loans, sum(disbursed_amount) as lent')->groupBy('loan_officer_id')->get()->keyBy('id');
        $collected = LoanRepayment::query()->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')->whereNotNull('loans.loan_officer_id')->where('loan_repayments.payment_method', '!=', JournalPoster::TOP_UP)->whereDate('loan_repayments.payment_date', '>=', $start)->whereDate('loan_repayments.payment_date', '<=', $end)->toBase()->selectRaw('loans.loan_officer_id as id, sum(loan_repayments.amount) as total')->groupBy('loans.loan_officer_id')->pluck('total', 'id');

        return User::where('institution_id', $institutionId)->where('is_active', true)->when($userId, fn ($query) => $query->whereKey($userId))->orderBy('name')->get()->toBase()->map(function (User $user) use ($targets, $clients, $loans, $collected): array {
            $reached = ['clients' => (int) ($clients[$user->id] ?? 0), 'loans' => (int) ($loans[$user->id]->loans ?? 0), 'lent' => (float) ($loans[$user->id]->lent ?? 0), 'collected' => (float) ($collected[$user->id] ?? 0)];
            $target = $targets->get($user->id);
            // Each part that has a target counts the same, and more than all of it still counts as all.
            $parts = $target ? collect($reached)->filter(fn ($value, string $part) => $target->$part > 0)->map(fn ($value, string $part) => min(1, $value / $target->$part)) : collect();

            return ['user' => $user, 'target' => $target, 'reached' => $reached, 'part' => $parts->isEmpty() ? null : round($parts->avg() * 100)];
        });
    }

    /**
     * The last six months: leads that came and applied, money lent, and talks with clients.
     *
     * @return Collection<string, array{came: int, applied: int, lent: float, talks: int}> By the name of the month.
     */
    public function trend(?int $userId = null): Collection
    {
        $start = CarbonImmutable::today()->startOfMonth()->subMonths(5);
        $month = fn (mixed $date): string => CarbonImmutable::parse($date)->format('Y-m');
        $own = fn (string $column) => fn ($query) => $query->when($userId, fn ($query) => $query->where($column, $userId));
        $leads = Lead::where('created_at', '>=', $start)->tap($own('assigned_to'))->get(['created_at', 'status']);
        $came = $leads->countBy(fn (Lead $lead) => $month($lead->created_at));
        $applied = $leads->where('status', 'Applied')->countBy(fn (Lead $lead) => $month($lead->created_at));
        $lent = Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereDate('disbursement_date', '>=', $start)->tap($own('loan_officer_id'))->get(['disbursement_date', 'disbursed_amount'])->groupBy(fn (Loan $loan) => $month($loan->disbursement_date))->map->sum('disbursed_amount');
        $talks = CrmContact::where('happened_at', '>=', $start)->tap($own('created_by'))->pluck('happened_at')->concat(FollowUp::where('last_action_date', '>=', $start)->tap($own('collection_officer_id'))->pluck('last_action_date'))->countBy($month);

        return collect(range(0, 5))->mapWithKeys(function (int $step) use ($start, $came, $applied, $lent, $talks): array {
            $key = $start->addMonths($step)->format('Y-m');

            return [$start->addMonths($step)->format('M') => ['came' => $came[$key] ?? 0, 'applied' => $applied[$key] ?? 0, 'lent' => (float) ($lent[$key] ?? 0), 'talks' => $talks[$key] ?? 0]];
        });
    }

    /**
     * Good borrowers who cleared their last loan and took no new one.
     *
     * @return Collection<int, Loan> Their last loans.
     */
    public function toWinBack(int $limit = 10): Collection
    {
        return Loan::with('client')->where('status', 'Paid')->whereDate('closed_date', '>=', today()->subDays(365))->whereDate('closed_date', '<=', today()->subDays(14))
            ->whereHas('client', fn ($client) => $client->where('is_active', true)->whereDoesntHave('loans', fn ($loans) => $loans->whereIn('status', ['Pending', 'Approved', 'Disbursed', 'Active', 'Written_Off'])))
            // Somebody already has them on the list.
            ->whereNotIn('client_id', CrmTask::open()->whereNotNull('client_id')->select('client_id'))
            ->latest('closed_date')->get()->unique('client_id')->take($limit)->values();
    }
}
