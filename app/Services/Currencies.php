<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Coa;
use App\Models\ExchangeRate;
use App\Models\Loan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loans and money accounts in other currencies. The books are kept in shillings: whenever a rate is written down, what
 * borrowers owe and what we hold in that currency is worth more or less, and the difference is a gain or a loss.
 */
class Currencies
{
    public const HOME = 'TZS';

    /** A rate that moved more than this from the last one is typed again before it counts. */
    private const JUMP = 0.1;

    /** From this many days on a rate is called old. */
    public const OLD_AFTER = 7;

    /** @var array<int, ?string> Account in the books => its currency, when it is not the shilling. */
    private array $accounts = [];

    public function __construct(private readonly RepaymentService $repayments, private readonly LoanSchedules $schedules, private readonly MoneyAccounts $money) {}

    /** @return array<string, string> */
    public static function names(): array
    {
        return config('currencies');
    }

    /** Money of another currency as people write it. Currencies of small worth have no cents. */
    public static function amount(float $shillings, float $rate): float
    {
        return $rate > 0 ? round($shillings / $rate, $rate >= 100 ? 2 : 0) : 0.0;
    }

    public static function write(string $currency, float $shillings, float $rate): string
    {
        return $currency.' '.number_format(self::amount($shillings, $rate), $rate >= 100 ? 2 : 0);
    }

    public static function latest(int $institutionId, string $currency, \DateTimeInterface|string|null $on = null): ?ExchangeRate
    {
        return ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId)->where('currency', $currency)->whereDate('starts_on', '<=', Carbon::parse($on ?? today())->toDateString())->orderByDesc('starts_on')->first();
    }

    /** @throws \DomainException */
    public static function rate(int $institutionId, string $currency, \DateTimeInterface|string|null $on = null): float
    {
        if ($currency === self::HOME) {
            return 1.0;
        }

        return self::latest($institutionId, $currency, $on)?->rate
            ?? throw new \DomainException("There is no exchange rate for {$currency}".($on ? ' on '.Carbon::parse($on)->format('d M Y') : '').'. Write it at Accounting, Currencies.');
    }

    /** @return array<string, float> Every currency that has a rate today. */
    public static function rates(int $institutionId): array
    {
        return ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId)->whereDate('starts_on', '<=', today()->toDateString())->orderBy('starts_on')->pluck('rate', 'currency')->map(fn ($rate) => (float) $rate)->all();
    }

    /**
     * Writes a rate down and brings everything in that currency to it.
     *
     * @return array{rate: ExchangeRate, loans: int, applications: int, left: list<string>}
     */
    public function record(int $institutionId, string $currency, float $rate, Carbon $day, ?int $userId, bool $isSure = false, ?string $source = null): array
    {
        $last = self::latest($institutionId, $currency, $day);
        if ($last && ! $isSure && abs($rate / $last->rate - 1) > self::JUMP) {
            throw new \DomainException('That is more than '.(self::JUMP * 100).'% away from the last rate, '.number_format($last->rate, 2).'. If it is right, tick that you are sure.');
        }

        return DB::transaction(function () use ($institutionId, $currency, $rate, $day, $userId, $source): array {
            $of = fn () => Loan::withoutGlobalScopes()->where('institution_id', $institutionId)->where('currency', $currency);
            $row = ExchangeRate::withoutGlobalScopes()->where('institution_id', $institutionId)->where('currency', $currency)->whereDate('starts_on', $day->toDateString())->lockForUpdate()->first() ?? new ExchangeRate(['institution_id' => $institutionId, 'currency' => $currency, 'starts_on' => $day->toDateString()]);
            $row->fill(['rate' => $rate, 'source' => $source, 'created_by' => $userId])->save();
            $before = $this->worth($institutionId);

            $left = [];
            $loans = 0;
            foreach ($of()->whereIn('status', ['Disbursed', 'Active'])->whereDate('disbursement_date', '<=', $day->toDateString())->get() as $loan) {
                $this->restate($loan, $rate, $day, $userId) ? $loans++ : $left[] = $loan->loan_no;
            }
            $applications = 0;
            // An application follows the rate of today; it was not paid out at any other.
            $now = self::rate($institutionId, $currency);
            foreach ($of()->whereIn('status', ['Pending', 'Approved_Level1', 'Approved'])->get() as $loan) {
                $this->bringApplication($loan, $now);
                $applications++;
            }
            foreach (BankAccount::withoutGlobalScopes()->where('institution_id', $institutionId)->where('currency', $currency)->whereNotNull('coa_id')->get() as $account) {
                $this->revalue($account, $rate, $day, $userId);
                // A rate for an earlier day does not change what the money is worth now.
                $this->revalue($account, $now, today(), $userId);
            }
            $row->update(['gain' => round((float) $row->gain + $this->worth($institutionId) - $before, 2)]);
            AuditLog::record('RATE', $row, $currency, '1 '.$currency.' = TZS '.number_format($rate, 2).' from '.$day->format('d M Y').'. '.$loans.' loans, '.$applications.' applications');

            return ['rate' => $row, 'loans' => $loans, 'applications' => $applications, 'left' => $left];
        });
    }

    /** What all exchange differences came to so far: gains above zero. */
    private function worth(int $institutionId): float
    {
        $ids = Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('code', [JournalPoster::EXCHANGE_GAIN, JournalPoster::EXCHANGE_LOSS])->pluck('id')->all();

        return -round(array_sum($this->money->balances($ids)), 2);
    }

    private function restate(Loan $loan, float $rate, Carbon $day, ?int $userId): bool
    {
        try {
            $this->repayments->restate($loan, $rate, $day, $userId);
        } catch (\DomainException) {
            // What was recorded since, or a closed month, does not let the rate in on its own day. The one of today then counts from today.
            try {
                $this->repayments->restate($loan, self::rate($loan->institution_id, $loan->currency), today(), $userId);
            } catch (\DomainException) {
                return false;
            }
        }
        $this->bringParts($loan->refresh());

        return true;
    }

    /** What is still to be paid out of a loan is a promise in its own currency. */
    private function bringParts(Loan $loan): void
    {
        foreach ($loan->payouts()->withoutGlobalScopes()->whereNull('paid_on')->get() as $part) {
            $old = (float) ($part->fx_rate ?: $loan->fx_rate);
            $part->update(['amount' => round(self::amount((float) $part->amount, $old) * (float) $loan->fx_rate), 'fx_rate' => $loan->fx_rate]);
        }
    }

    /** An application keeps its amount in its own currency; the shillings and the fees follow the rate. */
    public function bringApplication(Loan $loan, float $rate): void
    {
        $old = (float) $loan->fx_rate;
        if ($loan->currency === self::HOME || abs($old - $rate) < 0.0000005) {
            return;
        }
        DB::transaction(function () use ($loan, $rate, $old): void {
            $bring = fn (mixed $amount): float => round(self::amount((float) $amount, $old) * $rate);
            $loan->forceFill([
                'fx_rate' => $rate, 'applied_amount' => $bring($loan->applied_amount), 'approved_amount' => $loan->approved_amount === null ? null : $bring($loan->approved_amount),
                ...collect(['processing_fee', 'insurance_fee', 'other_fees', 'security_deposit', 'installment_fee'])->mapWithKeys(fn (string $fee) => [$fee => round((float) $loan->{$fee} * $rate / $old)])->all(),
                ...($loan->penalty_type === 'flat' ? ['penalty_rate' => round((float) $loan->penalty_rate * $rate / $old, 4)] : []),
            ]);
            $charges = $loan->charges()->get();
            $charges->each(fn ($charge) => $charge->update(['amount' => round((float) $charge->amount * $rate / $old)]));
            if ($charges->isNotEmpty()) {
                $loan->other_fees = $charges->sum('amount');
            }
            $loan->save();
            $parts = $loan->payouts()->withoutGlobalScopes()->get();
            $left = (float) $loan->approved_amount;
            foreach ($parts as $index => $part) {
                $amount = $index === $parts->count() - 1 ? $left : $bring($part->amount);
                $part->update(['amount' => $amount, 'fx_rate' => $rate]);
                $left -= $amount;
            }
            $this->schedules->build($loan, (float) ($loan->approved_amount ?? $loan->applied_amount));
            $loan->unsetRelation('payouts')->unsetRelation('charges')->unsetRelation('schedules');
        });
    }

    /** A loan written down as paid out on an earlier day goes through every rate since. */
    public function catchUp(Loan $loan, int $userId): void
    {
        if ($loan->currency === self::HOME) {
            return;
        }
        ExchangeRate::withoutGlobalScopes()->where('institution_id', $loan->institution_id)->where('currency', $loan->currency)->whereDate('starts_on', '>', $loan->disbursement_date->toDateString())->whereDate('starts_on', '<=', today()->toDateString())->orderBy('starts_on')->get()
            ->each(fn (ExchangeRate $rate) => $this->restate($loan->fresh(), $rate->rate, $rate->starts_on->copy(), $userId));
    }

    /** Brings the shillings in the books of an account to what its own money is worth. */
    public function revalue(BankAccount $account, float $rate, Carbon $day, ?int $userId): void
    {
        if ($account->currency === self::HOME) {
            return;
        }
        $upTo = $day->toDateString();
        $held = $this->money->foreign([$account->coa_id], $upTo)[$account->coa_id] ?? 0.0;
        $change = round($held * $rate - ($this->money->balances([$account->coa_id], $upTo)[$account->coa_id] ?? 0.0), 2);
        app(JournalPoster::class)->post(app(JournalPoster::class)->accountRevalued($account, $change, $rate, $upTo, $userId), again: true);
    }

    /**
     * The currency of an account in the books, when it is not the shilling.
     */
    public function ofAccount(int $coaId): ?string
    {
        if (! array_key_exists($coaId, $this->accounts)) {
            $currency = BankAccount::withoutGlobalScopes()->where('coa_id', $coaId)->value('currency');
            $this->accounts[$coaId] = $currency === self::HOME ? null : $currency;
        }

        return $this->accounts[$coaId];
    }

    /** A new account may take the place of one asked about before. */
    public function forget(): void
    {
        $this->accounts = [];
    }

    /**
     * What is owed to us and what we hold in each currency.
     *
     * @return Collection<string, array{rate: ?ExchangeRate, owed: float, loans: int, held: float, asked: int}> Amounts in the currency itself.
     */
    public function positions(int $institutionId): Collection
    {
        $loans = Loan::where('currency', '!=', self::HOME)->whereIn('status', ['Pending', 'Approved_Level1', 'Approved', 'Disbursed', 'Active'])->with('schedules')->get()->groupBy('currency');
        $accounts = BankAccount::where('institution_id', $institutionId)->where('currency', '!=', self::HOME)->whereNotNull('coa_id')->get()->groupBy('currency');
        $held = $this->money->foreign($accounts->flatten()->pluck('coa_id')->all());

        return collect(self::names())->keys()->mapWithKeys(function (string $currency) use ($institutionId, $loans, $accounts, $held): array {
            $running = ($loans[$currency] ?? collect())->filter->isRunning();

            return [$currency => [
                'rate' => self::latest($institutionId, $currency), 'loans' => $running->count(), 'asked' => ($loans[$currency] ?? collect())->count() - $running->count(),
                'owed' => round($running->sum(fn (Loan $loan) => self::amount((float) $loan->outstanding_principal, (float) $loan->fx_rate)), 2),
                'held' => round(($accounts[$currency] ?? collect())->sum(fn (BankAccount $account) => $held[$account->coa_id] ?? 0), 2),
            ]];
        })->filter(fn (array $position) => $position['rate'] || $position['loans'] || $position['held'] || $position['asked']);
    }
}
