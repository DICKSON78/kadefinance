<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CenterMeeting;
use App\Models\CenterMeetingAttendance;
use App\Models\Client;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The collection sheet of a center meeting: what each member should pay on the meeting date,
 * and the posting of what they paid onto their loans and savings.
 */
class CenterCollection
{
    public function __construct(private RepaymentService $repayments, private SavingsService $savings) {}

    /** @return Collection<int, array{client: Client, record: CenterMeetingAttendance|null, loans: Collection<int, array{loan: Loan, due: float, late: float, paid: float}>, savings: SavingsAccount|null, saved: float}> */
    public function sheet(CenterMeeting $meeting): Collection
    {
        $records = $meeting->attendance()->with('client')->get()->keyBy('client_id');
        $members = $meeting->center->members->concat($records->pluck('client')->filter())->unique('id')->sortBy('full_name');
        $date = $meeting->meeting_date;

        $paid = LoanRepayment::where('center_meeting_id', $meeting->id)->toBase()->groupBy('loan_id')->selectRaw('loan_id, SUM(amount) as paid')->pluck('paid', 'loan_id');
        $loans = Loan::whereIn('client_id', $members->pluck('id'))
            ->where(fn ($query) => $query->whereIn('status', ['Disbursed', 'Active'])->orWhereIn('id', $paid->keys()))
            ->with('schedules')->orderBy('id')->get()->groupBy('client_id');
        $saved = SavingsTransaction::where('center_meeting_id', $meeting->id)->where('type', 'Deposit')->whereNull('reversed_at')
            ->toBase()->groupBy('savings_account_id')->selectRaw('savings_account_id, SUM(amount) as saved')->pluck('saved', 'savings_account_id');
        $accounts = SavingsAccount::whereIn('client_id', $members->pluck('id'))->where('status', 'Active')->with('product')->orderBy('id')->get()->groupBy('client_id');

        return $members->map(fn (Client $client): array => [
            'client' => $client,
            'record' => $records->get($client->id),
            'loans' => $loans->get($client->id, collect())->map(function (Loan $loan) use ($date, $paid): array {
                $unpaid = fn (bool $before): float => (float) $loan->schedules
                    ->filter(fn (RepaymentSchedule $schedule) => $before ? $schedule->due_date?->lt($date) : $schedule->due_date?->lte($date))
                    ->sum(fn (RepaymentSchedule $schedule) => $schedule->unpaid());

                return ['loan' => $loan, 'due' => $unpaid(false), 'late' => $unpaid(true), 'paid' => (float) ($paid[$loan->id] ?? 0)];
            }),
            'savings' => $accounts->get($client->id)?->first(),
            'saved' => (float) $accounts->get($client->id, collect())->sum(fn (SavingsAccount $account) => $saved[$account->id] ?? 0),
        ])->values();
    }

    /** What the meeting has brought in so far. */
    public function collected(CenterMeeting $meeting): float
    {
        return (float) LoanRepayment::where('center_meeting_id', $meeting->id)->sum('amount')
            + (float) SavingsTransaction::where('center_meeting_id', $meeting->id)->where('type', 'Deposit')->whereNull('reversed_at')->sum('amount');
    }

    /**
     * Post everything typed on the sheet, or nothing when one line is wrong.
     *
     * @param  array<int, float|string|null>  $loans  Loan id => amount.
     * @param  array<int, float|string|null>  $savings  Savings account id => amount.
     * @param  float  $before  What the sheet showed as collected, so that sending it twice posts it once.
     */
    public function collect(CenterMeeting $meeting, array $loans, array $savings, string $method, float $before, int $userId): float
    {
        $loans = array_filter(array_map(fn ($amount) => round((float) $amount), $loans));
        $savings = array_filter(array_map(fn ($amount) => round((float) $amount), $savings));

        if ($loans === [] && $savings === []) {
            throw new \DomainException('Type at least one amount.');
        }
        if ($meeting->meeting_date->isFuture() || $meeting->status === 'Cancelled') {
            throw new \DomainException('Money can only be collected at a meeting that was held.');
        }

        return DB::transaction(function () use ($meeting, $loans, $savings, $method, $before, $userId): float {
            CenterMeeting::whereKey($meeting->id)->lockForUpdate()->first();
            if (round($this->collected($meeting) - $before, 2) != 0) {
                throw new \DomainException('This sheet has changed since you opened it. Check the amounts already collected and type only what is new.');
            }

            $members = $this->sheet($meeting)->pluck('client.id');
            $links = ['center_meeting_id' => $meeting->id];
            $byClient = [];

            foreach (Loan::whereIn('id', array_keys($loans))->whereIn('client_id', $members)->whereIn('status', ['Disbursed', 'Active'])->get() as $loan) {
                try {
                    $this->repayments->record($loan, $loans[$loan->id], $meeting->meeting_date, $method, 'Center '.$meeting->center->name, $userId, links: $links);
                } catch (\DomainException $e) {
                    throw new \DomainException("{$loan->client?->full_name}, {$loan->loan_no}: {$e->getMessage()}");
                }
                $byClient[$loan->client_id] = ($byClient[$loan->client_id] ?? 0) + $loans[$loan->id];
                unset($loans[$loan->id]);
            }

            foreach (SavingsAccount::whereIn('id', array_keys($savings))->whereIn('client_id', $members)->get() as $account) {
                $this->savings->deposit($account, $savings[$account->id], $method, 'Center '.$meeting->center->name, $userId, $links);
                $byClient[$account->client_id] = ($byClient[$account->client_id] ?? 0) + $savings[$account->id];
                unset($savings[$account->id]);
            }

            if ($loans !== [] || $savings !== []) {
                throw new \DomainException('One of the amounts is on a loan or account that is not on this sheet.');
            }

            foreach ($byClient as $clientId => $amount) {
                $record = CenterMeetingAttendance::firstOrNew(['meeting_id' => $meeting->id, 'client_id' => $clientId], ['present' => true, 'status' => 'Present']);
                $record->collected_amount = (float) $record->collected_amount + $amount;
                $record->save();
            }

            $meeting->update(['status' => 'Completed']);
            $total = array_sum($byClient);
            AuditLog::record('COLLECT', $meeting, $meeting->center->code, 'Collected TZS '.number_format($total).' from '.count($byClient).' member(s) at the meeting of '.$meeting->meeting_date->format('d M Y'));

            return $total;
        });
    }
}
