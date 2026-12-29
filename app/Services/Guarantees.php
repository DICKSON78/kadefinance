<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\SavingsAccount;
use Illuminate\Support\Facades\DB;

/** Savings held behind a loan. They stay in the account and earn interest, but cannot be taken out while the loan needs them. */
class Guarantees
{
    public function add(Loan $loan, SavingsAccount $account, float $amount, int $userId): LoanGuarantee
    {
        return DB::transaction(function () use ($loan, $account, $amount, $userId): LoanGuarantee {
            $account = SavingsAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (! in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active'], true)) {
                throw new \DomainException('This loan is closed.');
            }
            if ($account->status !== 'Active') {
                throw new \DomainException('The savings account is not active.');
            }
            if ($amount > $free = $account->freeToHold()) {
                throw new \DomainException('Only TZS '.number_format($free).' on this account is free to be held.');
            }
            $guarantee = LoanGuarantee::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'savings_account_id' => $account->id, 'amount' => $amount, 'created_by' => $userId]);
            AuditLog::record('HOLD', $loan, $loan->loan_no, 'TZS '.number_format($amount).' on '.$account->account_no.' of '.$account->client?->full_name.' is held for the loan');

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
            AuditLog::record('RELEASE', $loan, $loan->loan_no, 'Freed the savings held on '.$guarantee->account?->account_no);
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

        return floor(min($due, $guarantee->left(), (float) $guarantee->account?->balance));
    }

    /** The borrower did not pay, so the savings do. */
    public function take(LoanGuarantee $guarantee, float $amount, int $userId): void
    {
        DB::transaction(function () use ($guarantee, $amount, $userId): void {
            $guarantee = LoanGuarantee::whereKey($guarantee->id)->lockForUpdate()->firstOrFail();
            if ($amount > $most = $this->mayTake($guarantee)) {
                throw new \DomainException('At most TZS '.number_format($most).' can be taken now.');
            }
            app(SavingsService::class)->payFromGuarantee($guarantee, $amount, $userId);
        });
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
        $standing = LoanGuarantee::where('loan_id', $loan->id)->standing()->with('account')->get();
        $held = $standing->sum(fn (LoanGuarantee $one) => $one->left());
        $own = $standing->filter(fn (LoanGuarantee $one) => $one->account?->client_id === $loan->client_id)->sum(fn (LoanGuarantee $one) => $one->left());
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
