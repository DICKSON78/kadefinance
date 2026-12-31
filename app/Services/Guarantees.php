<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FixedDeposit;
use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\SavingsAccount;
use Illuminate\Support\Facades\DB;

/** Savings held behind a loan. They stay in the account and earn interest, but cannot be taken out while the loan needs them. */
class Guarantees
{
    public function add(Loan $loan, SavingsAccount|FixedDeposit $held, float $amount, int $userId): LoanGuarantee
    {
        return DB::transaction(function () use ($loan, $held, $amount, $userId): LoanGuarantee {
            $held = $held::whereKey($held->id)->lockForUpdate()->firstOrFail();
            $isDeposit = $held instanceof FixedDeposit;
            if (! in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true)) {
                throw new \DomainException('This loan is closed.');
            }
            if (! in_array($held->status, $isDeposit ? ['Active', 'Matured'] : ['Active'], true)) {
                throw new \DomainException($isDeposit ? 'The deposit has already ended.' : 'The savings account is not active.');
            }
            // Interest of a deposit is not counted: an early end may take it away.
            $free = $isDeposit ? max(0, min((float) $held->principal_amount, app(TermDeposits::class)->worthToday($held)) - $held->guaranteed()) : $held->freeToHold();
            if ($amount > $free) {
                throw new \DomainException('Only TZS '.number_format($free).' of this '.($isDeposit ? 'deposit' : 'account').' is free to be held.');
            }
            $guarantee = LoanGuarantee::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, $isDeposit ? 'fixed_deposit_id' : 'savings_account_id' => $held->id, 'amount' => $amount, 'created_by' => $userId]);
            AuditLog::record('HOLD', $loan, $loan->loan_no, 'TZS '.number_format($amount).' on '.$guarantee->place().' of '.$guarantee->owner()?->full_name.' is held for the loan');

            return $guarantee;
        });
    }

    /** Free it before the loan is over, as long as enough stays behind the loan. */
    public function release(LoanGuarantee $guarantee): void
    {
        DB::transaction(function () use ($guarantee): void {
            $guarantee = LoanGuarantee::whereKey($guarantee->id)->lockForUpdate()->firstOrFail();
            $loan = $guarantee->loan;
            if ($guarantee->released_at || $guarantee->left() <= 0) {
                throw new \DomainException('Nothing is held here any more.');
            }
            if ($loan->status === 'Written_Off' || $loan->daysOverdue() > 0) {
                throw new \DomainException('The loan is late, so the savings behind it stay held.');
            }
            $guarantee->update(['released_at' => now()]);
            if ($loan->status !== 'Pending' && $problems = $this->problems($loan, $loan->isActive() ? $loan->outstanding_principal : (float) $loan->approved_amount)) {
                throw new \DomainException($problems[0]);
            }
            AuditLog::record('RELEASE', $loan, $loan->loan_no, 'Freed the savings held on '.$guarantee->place());
        });
    }

    /** What may be taken now: only what is late, or what is owed on a written-off loan. */
    public function mayTake(LoanGuarantee $guarantee): float
    {
        $loan = $guarantee->loan;
        $due = match (true) {
            $loan->status === 'Written_Off' => app(Recoveries::class)->left($loan),
            $loan->isActive() => ceil((float) $loan->schedules()->whereDate('due_date', '<', today())->whereNotIn('status', ['Paid', 'Written_Off'])->sum('balance')),
            default => 0.0,
        };

        $there = $guarantee->deposit ? app(TermDeposits::class)->worthToday($guarantee->deposit) : (float) $guarantee->account?->balance;

        return floor(min($due, $guarantee->left(), $there));
    }

    /** The borrower did not pay, so the savings do. */
    public function take(LoanGuarantee $guarantee, float $amount, int $userId): void
    {
        DB::transaction(function () use ($guarantee, $amount, $userId): void {
            $guarantee = LoanGuarantee::whereKey($guarantee->id)->lockForUpdate()->firstOrFail();
            if ($amount > $most = $this->mayTake($guarantee)) {
                throw new \DomainException('At most TZS '.number_format($most).' can be taken now.');
            }
            if ($guarantee->deposit) {
                $this->endDeposit($guarantee->deposit, $userId);
                $guarantee = $guarantee->fresh();
            }
            app(SavingsService::class)->payFromGuarantee($guarantee, $amount, $userId);
        });
    }

    /** A deposit pays only as a whole: it ends into the savings of its owner, and the hold goes with it. */
    private function endDeposit(FixedDeposit $deposit, int $userId): void
    {
        $account = SavingsAccount::where('client_id', $deposit->client_id)->where('status', 'Active')->whereNull('blocked')
            ->where(fn ($query) => $query->whereKey($deposit->savings_account_id)->orWhere('kind', SavingsAccount::SINGLE))
            ->orderByRaw('id = ? desc', [(int) $deposit->savings_account_id])->orderBy('id')->first();
        if (! $account) {
            throw new \DomainException('Open a savings account for '.$deposit->client?->full_name.' first. The deposit ends into it, and what the loan does not need stays there.');
        }
        $deposit->update(['savings_account_id' => $account->id]);
        app(TermDeposits::class)->closeFixed($deposit, JournalPoster::FROM_SAVINGS, null, $userId);
    }

    /**
     * What is missing behind a loan of this size.
     *
     * @return list<string>
     */
    public function problems(Loan $loan, float $amount): array
    {
        $product = $loan->product;
        if ((float) $product?->own_savings_pct <= 0 && (float) $product?->guaranteed_pct <= 0) {
            return [];
        }
        $standing = LoanGuarantee::where('loan_id', $loan->id)->standing()->with(['account.client', 'deposit.client'])->get();
        $held = $standing->sum(fn (LoanGuarantee $one) => $one->left());
        $own = $standing->filter(fn (LoanGuarantee $one) => $one->owner()?->id === $loan->client_id)->sum(fn (LoanGuarantee $one) => $one->left());
        $problems = [];
        foreach ([[$product->own_savings_pct, $own, 'savings of the borrower'], [$product->guaranteed_pct, $held, 'savings of the borrower and guarantors']] as [$percent, $has, $whose]) {
            $needs = round($amount * (float) $percent / 100, 2);
            if ($has + 0.01 < $needs) {
                $problems[] = 'TZS '.number_format($needs)." of the {$whose} must be held, and TZS ".number_format($has).' is.';
            }
        }

        return $problems;
    }
}
