<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientRefund;
use App\Models\ComplianceFiling;
use App\Models\FixedDeposit;
use App\Models\Loan;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\MoneySending;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsTransaction;
use App\Models\ShareMovement;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * What the Financial Intelligence Unit has to hear of. Anti-Money Laundering (Electronic Funds Transfer and Cash
 * Transactions Reporting) Regulations, GN 420 of 2019: cash of 10,000 dollars or more and transfers of 1,000 dollars
 * or more, within five working days. Movements of one client on one day that come to 10,000 dollars count as one.
 */
class FiuReports
{
    public const CASH_DOLLARS = 10000;

    public const TRANSFER_DOLLARS = 1000;

    public const DAYS = 5;

    /** How far back the bell looks for what was forgotten. */
    public const LOOK_BACK = 60;

    /** Used while no rate of the dollar is written: far below the law, so nothing is missed. */
    private const WITHOUT_RATE = ['cash' => 10000000.0, 'transfer' => 1000000.0];

    public function __construct(private readonly WorkingDays $days) {}

    /** @return array{rate: ?float, cash: float, transfer: float} */
    public function limits(\DateTimeInterface|string|null $on = null): array
    {
        $rate = Currencies::latest((int) Tenant::currentId(), 'USD', $on)?->rate;

        return $rate ? ['rate' => (float) $rate, 'cash' => self::CASH_DOLLARS * $rate, 'transfer' => self::TRANSFER_DOLLARS * $rate] : ['rate' => null] + self::WITHOUT_RATE;
    }

    /**
     * What has to be sent for these days, oldest first.
     *
     * @return Collection<int, array{key: string, kind: string, date: Carbon, client: ?Client, type: string, method: string, amount: float, count: int, reference: string, due: Carbon, filing: ?ComplianceFiling}>
     */
    public function rows(string $from, string $to): Collection
    {
        $limits = [];
        $filed = ComplianceFiling::whereIn('kind', [ComplianceFiling::CASH, ComplianceFiling::TRANSFER])->get()->keyBy(fn (ComplianceFiling $filing): string => $filing->kind.'|'.$filing->about);

        return $this->moves($from, $to)->whereNotNull('kind')->groupBy(fn (array $move): string => $move['kind'].'|'.$move['date'].'|'.($move['client']?->id ?? 'none-'.$move['reference']))
            ->map(function (Collection $day, string $key) use (&$limits, $filed): ?array {
                $first = $day->first();
                $limit = $limits[$first['date']] ??= $this->limits($first['date']);
                $sum = (float) $day->sum('amount');
                $isCash = $first['kind'] === ComplianceFiling::CASH;
                if ($sum < $limit['cash'] && ($isCash || $day->max('amount') < $limit['transfer'])) {
                    return null;
                }
                // Small transfers of that day stay out, unless only together they reach the limit.
                $counted = $isCash || $sum >= $limit['cash'] ? $day : $day->where('amount', '>=', $limit['transfer']);
                $list = fn (string $name): string => $counted->pluck($name)->filter()->unique()->implode(' + ');
                $date = Carbon::parse($first['date']);

                return [
                    'key' => $key, 'kind' => $first['kind'], 'date' => $date, 'client' => $first['client'], 'type' => $list('type'), 'method' => $list('method'), 'amount' => (float) $counted->sum('amount'),
                    'count' => $counted->count(), 'reference' => $list('reference'), 'due' => $this->due($date), 'filing' => $filed->get($key),
                ];
            })->filter()->sortBy(fn (array $row): string => $row['date']->toDateString().$row['key'])->values();
    }

    /** Those not sent yet, looking back far enough to catch what was forgotten. */
    public function waiting(): Collection
    {
        return $this->rows(today()->subDays(self::LOOK_BACK)->toDateString(), today()->toDateString())->whereNull('filing')->values();
    }

    /** The bell asks often and the books answer slowly, so the number is kept for some minutes. */
    public function waitingCount(): int
    {
        return (int) cache()->remember('fiu-waiting-'.Tenant::currentId(), now()->addMinutes(10), fn (): int => $this->waiting()->count());
    }

    /** @param  list<string>  $keys */
    public function markSent(array $keys, string $from, string $to, string $sentOn, ?string $reference): int
    {
        $rows = $this->rows($from, $to)->whereNull('filing')->whereIn('key', $keys);
        DB::transaction(function () use ($rows, $sentOn, $reference): void {
            foreach ($rows as $row) {
                ComplianceFiling::create(['institution_id' => Tenant::require(), 'kind' => $row['kind'], 'about' => explode('|', $row['key'], 2)[1], 'sent_on' => $sentOn, 'reference' => $reference, 'created_by' => Auth::id()]);
            }
        });
        if ($rows->isNotEmpty()) {
            AuditLog::record('SEND', Tenant::institution(), null, $rows->count().' large transactions marked as sent to the FIU');
            cache()->forget('fiu-waiting-'.Tenant::currentId());
        }

        return $rows->count();
    }

    /**
     * Signs in the last month that deserve a look: cash in pieces that each stay under the limit, and a loan cleared
     * with much cash long before its time. They prove nothing; somebody has to decide.
     *
     * @return Collection<int, array{key: string, client: Client, what: string, why: string, amount: float, date: Carbon}>
     */
    public function signs(): Collection
    {
        $limit = $this->limits()['cash'];
        $cleared = ComplianceFiling::where('kind', ComplianceFiling::CLEARED)->pluck('about')->all();
        $moves = $this->moves(today()->subDays(30)->toDateString(), today()->toDateString())->where('kind', ComplianceFiling::CASH)->whereNotNull('client');

        $split = $moves->where('amount', '<', $limit)->groupBy(fn (array $move): int => $move['client']->id)->map(function (Collection $mine) use ($limit): ?array {
            $mine = $mine->sortBy('date')->values();
            foreach ($mine as $start) {
                $week = $mine->whereBetween('date', [$start['date'], Carbon::parse($start['date'])->addDays(6)->toDateString()]);
                if ($week->count() >= 3 && $week->sum('amount') >= $limit) {
                    return ['key' => 'split|'.$start['client']->id.'|'.$start['date'], 'client' => $start['client'], 'what' => 'Cash in pieces', 'why' => 'Multiple cash deposits below CTR threshold', 'amount' => (float) $week->sum('amount'), 'date' => Carbon::parse($week->last()['date'])];
                }
            }

            return null;
        })->filter()->values();

        $early = Loan::with('client')->where('status', 'Paid')->whereDate('closed_date', '>=', today()->subDays(30))->whereNotNull('maturity_date')->whereNotNull('disbursement_date')->get()
            ->filter(fn (Loan $loan): bool => $loan->client && $loan->disbursement_date->diffInDays($loan->closed_date) * 3 <= $loan->disbursement_date->diffInDays($loan->maturity_date)
                && $moves->filter(fn (array $move): bool => $move['type'] === 'Loan repayment' && $move['client']->id === $loan->client_id)->sum('amount') >= $limit / 2)
            ->map(fn (Loan $loan): array => ['key' => 'early|'.$loan->id, 'client' => $loan->client, 'what' => 'Loan '.$loan->loan_no.' cleared early in cash', 'why' => 'Early repayment with unclear source', 'amount' => (float) $loan->disbursed_amount, 'date' => $loan->closed_date]);

        return $split->concat($early)->reject(fn (array $sign): bool => in_array($sign['key'], $cleared, true))->values();
    }

    /** Somebody looked, and it was fine. */
    public function clear(string $key, string $why): void
    {
        $sign = $this->signs()->firstWhere('key', $key) ?? throw new \DomainException('This was already looked at.');
        ComplianceFiling::create(['institution_id' => Tenant::require(), 'kind' => ComplianceFiling::CLEARED, 'about' => $key, 'sent_on' => today(), 'reference' => $why, 'created_by' => Auth::id()]);
        AuditLog::record('CHECK', $sign['client'], $sign['client']->client_no, $sign['what'].' was looked at and is fine: '.$why);
    }

    private function due(Carbon $date): Carbon
    {
        $due = $date->copy();
        for ($found = 0, $tries = 0; $found < self::DAYS && $tries < 90; $tries++) {
            $found += $due->addDay()->isWeekday() && $this->days->isWorking($due, (int) Tenant::currentId(), null) ? 1 : 0;
        }

        return $due;
    }

    /** A cheque is neither cash nor an electronic transfer. */
    private function kind(string $method): ?string
    {
        return match (strtolower($method)) {
            'cash' => ComplianceFiling::CASH,
            'cheque', 'check' => null,
            default => ComplianceFiling::TRANSFER,
        };
    }

    /** @return Collection<int, array{client: ?Client, date: string, type: string, method: string, kind: ?string, amount: float, reference: string}> Money that came in or went out. */
    private function moves(string $from, string $to): Collection
    {
        $moves = collect();
        $add = fn (?Client $client, $date, string $type, ?string $method, float $amount, ?string $reference) => $moves->push([
            'client' => $client, 'date' => Carbon::parse($date)->toDateString(), 'type' => $type,
            'method' => str_replace('_', ' ', $method ?: 'Cash'), 'kind' => $this->kind($method ?: 'Cash'), 'amount' => $amount, 'reference' => (string) $reference,
        ]);

        LoanRepayment::with('loan.client')->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->whereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::OWN_COVER, JournalPoster::TOP_UP, JournalPoster::FROM_SALARY])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->payment_date, 'Loan repayment', $row->payment_method, (float) $row->amount, $row->payment_no));

        // What went to borrowers, net of fees. A payout that was undone or came back moved nothing.
        MoneySending::with(['loan.client', 'loan.vendor'])->whereDate('sent_on', '>=', $from)->whereDate('sent_on', '<=', $to)->whereNotIn('status', [MoneySending::TAKEN_BACK, MoneySending::NOT_RECEIVED])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->sent_on, $row->loan?->givesGoods() ? 'Loan paid to the seller' : 'Loan payout', $row->method, (float) $row->amount, $row->reference ?: $row->loan?->loan_no));
        LoanRecovery::with('loan.client')->whereNull('reversed_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->whereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::OWN_COVER])->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->paid_on, 'Payment of a written-off loan', $row->payment_method, (float) $row->amount, $row->receipt_no));
        ClientRefund::with('loan.client')->whereNull('reversed_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->where('payment_method', '!=', JournalPoster::FROM_SAVINGS)->get()
            ->each(fn ($row) => $add($row->loan?->client, $row->paid_on, 'Money given back to a borrower', $row->payment_method, (float) $row->amount, $row->reference ?: $row->loan?->loan_no));

        SavingsTransaction::with('account.client')->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->whereIn('type', ['Deposit', 'Withdrawal'])->whereNull('reversed_at')
            ->where(fn ($query) => $query->whereNull('payment_method')->orWhereNotIn('payment_method', [JournalPoster::FROM_SAVINGS, JournalPoster::BROUGHT_OVER]))->get()
            ->each(fn ($row) => $add($row->account?->client, $row->created_at, 'Savings '.strtolower($row->type), $row->payment_method, (float) $row->amount, $row->reference));

        $inside = [JournalPoster::FROM_SAVINGS, JournalPoster::BROUGHT_OVER];
        // What was put in, and the interest not paid out before, less the tax on that part.
        $handed = function (float $principal, FixedDeposit|RecurringDeposit $row): float {
            $interest = (float) $row->interest_paid;
            $rest = max(0, $interest - (float) $row->interest_paid_out);

            return round($principal + ($interest > 0 ? $rest - (float) $row->tax_withheld * $rest / $interest : 0), 2);
        };
        ShareMovement::with('account.client')->whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to)->whereNull('reversed_at')->whereNotIn('payment_method', $inside)->get()
            ->each(fn ($row) => $add($row->account?->client, $row->moved_on, 'Shares '.strtolower($row->type), $row->payment_method, (float) $row->amount, 'Shares '.$row->id));
        FixedDeposit::with('client')->whereDate('start_date', '>=', $from)->whereDate('start_date', '<=', $to)->whereNull('renewed_from_id')->where('status', '!=', 'Cancelled')
            ->where(fn ($query) => $query->whereNull('payment_method')->orWhereNotIn('payment_method', $inside))->get()
            ->each(fn ($row) => $add($row->client, $row->start_date, 'Fixed deposit', $row->payment_method, (float) $row->principal_amount, $row->deposit_no));
        FixedDeposit::with('client')->where('status', 'Closed')->whereDate('closed_date', '>=', $from)->whereDate('closed_date', '<=', $to)->where(fn ($query) => $query->whereNull('paid_into')->orWhere('paid_into', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->client, $row->closed_date, 'Fixed deposit paid back', $row->paid_into, $handed((float) $row->principal_amount, $row), $row->deposit_no));
        RecurringDepositInstallment::with('recurringDeposit.client')->whereHas('recurringDeposit')->where('status', 'Paid')->whereDate('paid_date', '>=', $from)->whereDate('paid_date', '<=', $to)->where(fn ($query) => $query->whereNull('payment_method')->orWhere('payment_method', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->recurringDeposit->client, $row->paid_date, 'Contribution to a deposit', $row->payment_method, (float) $row->amount, $row->recurringDeposit->deposit_no));
        RecurringDeposit::with('client')->where('status', 'Closed')->whereDate('closed_date', '>=', $from)->whereDate('closed_date', '<=', $to)->where(fn ($query) => $query->whereNull('paid_into')->orWhere('paid_into', '!=', JournalPoster::FROM_SAVINGS))->get()
            ->each(fn ($row) => $add($row->client, $row->closed_date, 'Recurring deposit paid back', $row->paid_into, $handed((float) $row->installment_amount * $row->paid_installments, $row), $row->deposit_no));

        return $moves;
    }
}
