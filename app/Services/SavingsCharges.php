<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Charges on savings accounts: added by staff, taken with a withdrawal, or coming round by themselves. */
class SavingsCharges
{
    public function __construct(private readonly JournalPoster $journals) {}

    /** A charge that staff add now. The money must be there. */
    public function add(SavingsAccount $account, Charge $charge, int $userId): ChargeApplication
    {
        return DB::transaction(function () use ($account, $charge, $userId): ChargeApplication {
            $account = $this->lock($account);
            $amount = $charge->amountOn(max(0, (float) $account->balance));
            if ($amount <= 0) {
                throw new \DomainException('This charge comes to zero here.');
            }
            if ($account->isBlocked('out')) {
                throw new \DomainException($account->blockedText());
            }
            if ($account->status !== 'Active' || $account->freeToSpend() < $amount) {
                throw new \DomainException('The account must be active and hold at least TZS '.number_format($amount).'.');
            }

            return $this->take($account, $this->note($account, $charge, $amount, $userId), $userId);
        });
    }

    /** What a withdrawal of this amount costs. */
    public function ofWithdrawal(SavingsAccount $account, float $amount): float
    {
        return (float) $this->withdrawalCharges($account)->sum(fn (Charge $charge) => $charge->amountOn($amount));
    }

    /** Call inside the transaction of the withdrawal, after it. */
    public function takeForWithdrawal(SavingsAccount $account, float $amount, int $userId, ?SavingsTransaction $withdrawal = null): void
    {
        foreach ($this->withdrawalCharges($account) as $charge) {
            if (($fee = $charge->amountOn($amount)) > 0) {
                $this->take($account, $this->note($account, $charge, $fee, $userId, of: $withdrawal), $userId);
            }
        }
    }

    /** @return Collection<int, ChargeApplication> What was taken with a withdrawal. */
    public function ofTransaction(SavingsTransaction $transaction): Collection
    {
        return ChargeApplication::withoutGlobalScopes()->where('savings_transaction_id', $transaction->id)->where('status', 'Collected')->get();
    }

    /** A new account owes these; the first deposit pays them. */
    public function opened(SavingsAccount $account, int $userId): void
    {
        foreach ($this->charges($account, Charge::ACTIVATION) as $charge) {
            if (($amount = $charge->amountOn((float) $account->balance)) > 0) {
                $this->note($account, $charge, $amount, $userId, 'opening', today());
            }
        }
    }

    /** Pays the charges that are due, oldest first, as far as the money goes. Returns what was taken. */
    public function collect(SavingsAccount $account, int $userId): float
    {
        return DB::transaction(function () use ($account, $userId): float {
            $account = $this->lock($account);
            $taken = 0.0;
            foreach ($account->status === 'Active' && ! $account->isBlocked('out') ? $account->chargesDue()->withoutGlobalScopes()->with(['charge' => fn ($query) => $query->withoutGlobalScopes()])->get() : [] as $due) {
                // A charge for being below zero may take the account further below.
                if ($due->charge->collection_type !== Charge::OVERDRAWN && $account->freeToSpend() < (float) $due->amount) {
                    break;
                }
                $this->take($account, $due, $userId);
                $taken += (float) $due->amount;
            }

            return $taken;
        });
    }

    public function waive(ChargeApplication $due, string $reason, int $userId): void
    {
        DB::transaction(function () use ($due, $reason, $userId): void {
            $due = ChargeApplication::whereKey($due->id)->lockForUpdate()->firstOrFail();
            if ($due->status !== ChargeApplication::DUE) {
                throw new \DomainException('This charge is not due any more.');
            }
            $due->update(['status' => 'Waived', 'waive_reason' => $reason, 'waived_by' => $userId]);
            $account = SavingsAccount::findOrFail($due->reference_id);
            AuditLog::record('WAIVE', $account, $account->account_no, "{$due->charge->name} of TZS ".number_format((float) $due->amount).' waived: '.$reason);
        });
    }

    /** @return Collection<int, Charge> Charges that come round by themselves, of all institutions. */
    public function repeating(): Collection
    {
        return Charge::withoutGlobalScopes()->where('is_active', true)->whereIn('module', ['savings', 'both'])->whereIn('collection_type', Charge::REPEATS)->where(fn (Builder $begun) => $begun->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))->get();
    }

    /** Writes down one charge of this period on every account that must pay it. Running it twice changes nothing. */
    public function fallDue(Charge $charge, Carbon $date): int
    {
        [$period, $day] = $this->period($charge, $date);
        // A charge made after its day of this period starts with the next one.
        if ($day->gt($date) || $charge->created_at->copy()->startOfDay()->gt($day)) {
            return 0;
        }
        $unused = SavingsAccount::withoutGlobalScopes()->where('institution_id', $charge->institution_id)->untouchedSince($date->copy()->subMonthsNoOverflow(SavingsAccount::INACTIVE_MONTHS))->select('id');
        $accounts = SavingsAccount::withoutGlobalScopes()->where('institution_id', $charge->institution_id)->where('status', 'Active')
            ->when($charge->savings_product_id, fn (Builder $query, int $id) => $query->where('product_id', $id))
            // The law allows no fee for keeping an account that nobody uses.
            ->when($charge->collection_type !== Charge::OVERDRAWN, fn (Builder $query) => $query->where('is_dormant', false)->whereNotIn('id', $unused))
            ->when($charge->collection_type === Charge::OVERDRAWN, fn (Builder $query) => $query->where('balance', '<', 0))
            ->where(fn (Builder $opened) => $opened->whereNull('opened_at')->orWhere('opened_at', '<', $day->copy()->addDay()))
            ->whereNotExists(fn ($query) => $query->from('charge_applications')->whereColumn('reference_id', 'savings_accounts.id')->where('reference_type', 'savings_account')->where('charge_id', $charge->id)->where('period', $period));
        $count = 0;
        foreach ($accounts->lazyById(200) as $account) {
            $amount = $charge->amountOn(abs((float) $account->balance));
            // Nor one from an account that holds less than the fee.
            if ($charge->collection_type !== Charge::OVERDRAWN && (float) $account->balance < $amount) {
                continue;
            }
            if ($amount > 0) {
                $this->note($account, $charge, $amount, (int) $charge->created_by, $period, $day);
                $count++;
            }
        }

        return $count;
    }

    /** @return array{string, Carbon} The name of the period, and the day in it on which the charge is due. */
    private function period(Charge $charge, Carbon $date): array
    {
        $day = max(1, (int) $charge->due_day);

        return match ($charge->collection_type) {
            Charge::WEEKLY => [$date->format('o-\WW'), $date->copy()->startOfWeek()->addDays(min(7, $day) - 1)],
            Charge::YEARLY => [$date->format('Y'), $this->dayOf($date->copy()->startOfYear()->month(max(1, (int) $charge->due_month)), $day)],
            default => [$date->format('Y-m'), $this->dayOf($date, $day)],
        };
    }

    private function dayOf(Carbon $month, int $day): Carbon
    {
        return $month->copy()->startOfMonth()->addDays(min($day, $month->daysInMonth) - 1);
    }

    /** @return Collection<int, Charge> */
    private function withdrawalCharges(SavingsAccount $account): Collection
    {
        return $this->charges($account, Charge::WITHDRAWAL);
    }

    /** @return Collection<int, Charge> */
    private function charges(SavingsAccount $account, string $when): Collection
    {
        return Charge::withoutGlobalScopes()->where('institution_id', $account->institution_id)->usableOn('savings', $when, $account->product_id)->get();
    }

    private function note(SavingsAccount $account, Charge $charge, float $amount, int $userId, ?string $period = null, ?Carbon $due = null, ?SavingsTransaction $of = null): ChargeApplication
    {
        $note = new ChargeApplication([
            'charge_id' => $charge->id, 'reference_type' => 'savings_account', 'reference_id' => $account->id, 'amount' => $amount, 'status' => ChargeApplication::DUE,
            'period' => $period, 'due_on' => ($due ?? today())->toDateString(), 'institution_id' => $account->institution_id, 'created_by' => $userId ?: null, 'savings_transaction_id' => $of?->id,
        ]);
        $note->save();

        return $note->setRelation('charge', $charge);
    }

    private function take(SavingsAccount $account, ChargeApplication $application, int $userId): ChargeApplication
    {
        $application->update(['status' => 'Collected', 'collected_at' => now()]);
        $transaction = app(SavingsService::class)->takeCharge($account, (float) $application->amount, $application->charge->name, 'CHG-'.str_pad((string) $application->id, 6, '0', STR_PAD_LEFT), $userId);
        $transaction->update(['journal_id' => $this->journals->post($this->journals->charge($application, $account))?->id]);

        return $application;
    }

    private function lock(SavingsAccount $account): SavingsAccount
    {
        return SavingsAccount::withoutGlobalScopes()->whereKey($account->id)->lockForUpdate()->firstOrFail();
    }
}
