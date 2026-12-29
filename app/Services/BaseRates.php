<?php

namespace App\Services;

use App\Models\BaseRate;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanProduct;
use Carbon\Carbon;
use Illuminate\Support\LazyCollection;

/** Loans whose interest follows a base rate. */
class BaseRates
{
    /** A loan not paid out yet always has the rate of today. */
    public function refresh(Loan $loan, ?Carbon $date = null): void
    {
        $rate = $this->rate($loan, $date ?? today());
        if ($rate !== null && abs($rate - (float) $loan->interest_rate) >= 0.00005) {
            $loan->update(['interest_rate' => $rate]);
        }
    }

    /** What the loan adds to its base rate after somebody agreed on another rate with the borrower. */
    public function marginOf(Loan $loan, float $rate): float
    {
        $value = $this->rateOf($loan)?->valueOn(today());

        return $value ? round($rate * ($loan->rate_frequency === 'annually' ? 1 : 12) - (float) $value->rate, 4) : (float) $loan->rate_margin;
    }

    /** @return LazyCollection<int, Loan> Running loans that follow a base rate. */
    public function followers(): LazyCollection
    {
        return Loan::withoutGlobalScopes()->whereNotNull('base_rate_id')->whereIn('status', ['Disbursed', 'Active'])->lazyById(200);
    }

    /** Gives a running loan the rate of a day, if that is another one than it has. */
    public function reprice(Loan $loan, Carbon $date): bool
    {
        $rate = $this->rate($loan, $date);
        if ($rate === null || abs($rate - (float) $loan->interest_rate) < 0.00005) {
            return false;
        }
        $starts = $this->rateOf($loan)->valueOn($date)->starts_on;
        $user = (int) ($loan->disbursed_by ?? $loan->created_by);
        $change = fn (Carbon $day): LoanAdjustment => app(RepaymentService::class)->adjust($loan, new LoanAdjustment(['kind' => LoanAdjustment::RATE, 'rate' => $rate, 'happened_on' => $day->toDateString(), 'reason' => 'The base rate changed']), $user);
        try {
            $change($starts->max($loan->disbursement_date ?? $starts));
        } catch (\DomainException) {
            // A payment was already counted after the rate changed, so the new rate counts from today.
            $change($date);
        }

        return true;
    }

    /** Products show the rate that a new loan would get. */
    public function refreshProducts(Carbon $date): void
    {
        LoanProduct::withoutGlobalScopes()->whereNotNull('base_rate_id')->get()->each(function (LoanProduct $product) use ($date): void {
            $rate = BaseRate::withoutGlobalScopes()->find($product->base_rate_id)?->rateFor($date, (float) $product->rate_margin, $product->rate_frequency);
            if ($rate !== null) {
                $product->update(['interest_rate' => $rate]);
            }
        });
    }

    private function rate(Loan $loan, Carbon $date): ?float
    {
        return $this->rateOf($loan)?->rateFor($date, (float) $loan->rate_margin, $loan->rate_frequency);
    }

    private function rateOf(Loan $loan): ?BaseRate
    {
        return $loan->base_rate_id ? BaseRate::withoutGlobalScopes()->find($loan->base_rate_id) : null;
    }
}
