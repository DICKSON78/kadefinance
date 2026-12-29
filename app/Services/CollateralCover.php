<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Collateral;
use App\Models\CollateralSale;
use App\Models\CollateralShortfall;
use App\Models\CollateralValuation;
use App\Models\Loan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What collateral is worth to a loan. Prices of gold, cars, crops and animals move, so a value counts only
 * for a time and only in part, and a running loan is looked at again every night.
 */
class CollateralCover
{
    public function __construct(private readonly JournalPoster $journals) {}

    /** The part of an item's value that may be lent against. An old value counts for nothing until it is valued again. */
    public function lendable(Collateral $item, ?Carbon $on = null): float
    {
        return $item->status !== 'Active' || $this->isOutdated($item, $on) ? 0.0 : round((float) $item->value * $this->share($item) / 100, 2);
    }

    public function share(Collateral $item): float
    {
        return $item->security_id ? $item->security->lent_share : (float) (LendingLimits::settings((int) $item->institution_id)['types'][$item->collateral_type_id]['share'] ?? 100);
    }

    public function isOutdated(Collateral $item, ?Carbon $on = null): bool
    {
        $days = $item->security_id ? $item->security->price_days : (int) (LendingLimits::settings((int) $item->institution_id)['types'][$item->collateral_type_id]['days'] ?? 0);

        return $days > 0 && ($item->valuation_date ?? $item->created_at)->copy()->startOfDay()->addDays($days)->lt(($on ?? today())->copy()->startOfDay());
    }

    /** What all the items of a loan count for. An item behind several loans covers the oldest one first. */
    public function cover(Loan $loan, ?Carbon $on = null, ?Collateral $without = null): float
    {
        return round($this->items($loan)->where('id', '!=', $without?->id)->sum(function (Collateral $item) use ($loan, $on): float {
            $earlier = $item->securedLoans()->filter(fn (Loan $other) => $other->id < $loan->id && in_array($other->status, ['Approved', 'Disbursed', 'Active'], true));

            return max(0, $this->lendable($item, $on) - $earlier->sum(fn (Loan $other) => $other->status === 'Approved' ? (float) $other->approved_amount : $other->outstanding_principal));
        }), 2);
    }

    /** @return Collection<int, Collateral> Items held for the loan, its own and those it shares. */
    public function items(Loan $loan): Collection
    {
        return Collateral::withoutGlobalScopes()->where('status', 'Active')
            ->where(fn ($query) => $query->where('loan_id', $loan->id)->orWhereExists(fn ($shared) => $shared->from('collateral_loans')->whereColumn('collateral_loans.collateral_id', 'collaterals.id')->where('collateral_loans.loan_id', $loan->id)))
            ->with(['security' => fn ($query) => $query->withoutGlobalScopes(), 'loan' => fn ($query) => $query->withoutGlobalScopes(), 'otherLoans' => fn ($query) => $query->withoutGlobalScopes(), 'type'])->get();
    }

    public function required(Loan $loan, ?float $principal = null): float
    {
        return round(($principal ?? $loan->outstanding_principal) * (float) $loan->min_cover / 100, 2);
    }

    public function gap(Loan $loan, ?float $principal = null, ?Carbon $on = null): float
    {
        return round(max(0, $this->required($loan, $principal) - $this->cover($loan, $on)), 2);
    }

    /** @param  array{value: float|string, valued_on: string, valued_by?: string|null, note?: string|null}  $data */
    public function revalue(Collateral $item, array $data, ?int $userId): void
    {
        DB::transaction(function () use ($item, $data, $userId): void {
            $item = Collateral::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->status !== 'Active') {
                throw new \DomainException('This item is no longer held.');
            }
            if ($item->valuation_date?->gt($data['valued_on'])) {
                throw new \DomainException('A later value, of '.$item->valuation_date->format('d M Y').', is already recorded.');
            }
            // What it was worth before stays readable.
            if (! $item->valuations()->exists()) {
                CollateralValuation::create(['institution_id' => $item->institution_id, 'collateral_id' => $item->id, 'value' => $item->value, 'valued_on' => $item->valuation_date ?? $item->created_at, 'created_by' => $item->created_by]);
            }
            CollateralValuation::create($data + ['institution_id' => $item->institution_id, 'collateral_id' => $item->id, 'created_by' => $userId]);
            $before = (float) $item->value;
            $item->update(['value' => $data['value'], 'valuation_date' => $data['valued_on']]);
            AuditLog::record('REVALUE', $item, $item->loan?->loan_no, $item->description.': TZS '.number_format($before).' to TZS '.number_format((float) $data['value']));
            $item->securedLoans()->each(fn (Loan $loan) => $this->look($loan));
        });
    }

    /** Opens, updates or ends the shortfall of a loan. Returns it when it is new. */
    public function look(Loan $loan, ?Carbon $on = null): ?CollateralShortfall
    {
        $on ??= today();
        $open = CollateralShortfall::withoutGlobalScopes()->where('loan_id', $loan->id)->whereNull('cured_on')->first();
        $gap = $loan->isActive() && (float) $loan->min_cover > 0 ? $this->gap($loan, on: $on) : 0.0;

        if ($gap <= 0) {
            $open?->update(['cured_on' => $on->toDateString()]);

            return null;
        }
        if ($open) {
            $open->update(['amount' => $gap]);

            return null;
        }

        return CollateralShortfall::create(['institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'amount' => $gap, 'found_on' => $on->toDateString(),
            'cure_by' => $on->copy()->addDays(LendingLimits::settings((int) $loan->institution_id)['cure_days'])->toDateString()]);
    }

    /** Why the item, or some units of it, cannot go back to the borrower now. Null when it can. */
    public function whyNotRelease(Collateral $item): ?string
    {
        if ($item->status !== 'Active') {
            return 'This item is no longer held.';
        }
        foreach ($item->securedLoans() as $loan) {
            if ($loan->status === 'Written_Off') {
                return 'Collateral of a written-off loan stays held.';
            }
            if (! in_array($loan->status, ['Approved', 'Disbursed', 'Active'], true)) {
                continue;
            }
            if ((float) $loan->min_cover <= 0) {
                return 'Collateral stays held until every loan it secures is fully paid.';
            }
            $needed = $this->required($loan, $loan->status === 'Approved' ? (float) $loan->approved_amount : null);
            if ($loan->daysOverdue() > 0 || $this->cover($loan, null, $item) < $needed) {
                return $loan->daysOverdue() > 0 ? "Loan {$loan->loan_no} is late, so nothing is given back." : "Without it, loan {$loan->loan_no} would not be covered: TZS ".number_format($needed).' is needed.';
            }
        }

        return null;
    }

    /** Give the item back, or only some units of it. */
    public function release(Collateral $item, ?float $quantity = null): Collateral
    {
        return DB::transaction(function () use ($item, $quantity): Collateral {
            $item = $this->part(Collateral::whereKey($item->id)->lockForUpdate()->firstOrFail(), $quantity);
            if ($problem = $this->whyNotRelease($item)) {
                throw new \DomainException($problem);
            }
            $item->update(['status' => 'Released', 'released_at' => now()]);
            AuditLog::record('COLLATERAL_RELEASE', $item->loan, $item->loan->loan_no, 'Collateral released: '.$item->label());

            return $item;
        });
    }

    /** The units asked for as an item of their own; the rest stays where it was. */
    private function part(Collateral $item, ?float $quantity): Collateral
    {
        if ($quantity === null || ! $item->quantity || $quantity === $item->quantity) {
            return $item;
        }
        if ($quantity <= 0 || $quantity > $item->quantity) {
            throw new \DomainException('Only '.$item->label().' is held.');
        }
        $value = round((float) $item->value * $quantity / $item->quantity, 2);
        $part = $item->replicate(['quantity', 'value'])->fill(['quantity' => $quantity, 'value' => $value]);
        $part->save();
        $part->otherLoans()->attach($item->otherLoans->modelKeys());
        $item->update(['quantity' => round($item->quantity - $quantity, 4), 'value' => round((float) $item->value - $value, 2)]);

        return $part;
    }

    /** Why the item may not be sold for this loan now, or null when it may. */
    public function whyNotSell(Collateral $item, Loan $loan): ?string
    {
        $late = $loan->daysOverdue() > 0;
        $expired = CollateralShortfall::where('loan_id', $loan->id)->whereNull('cured_on')->whereDate('cure_by', '<', today())->exists();

        return match (true) {
            $item->status !== 'Active' => 'This item is no longer held.',
            ! $item->securedLoans()->contains('id', $loan->id) => 'This item does not secure the loan.',
            $loan->status === 'Written_Off' || ($loan->isActive() && ($late || $expired)) => null,
            default => 'Collateral is sold only when the loan is late or written off, or when a shortfall was not made good in time.',
        };
    }

    /**
     * The money of a sale pays its costs, then the loan. The rest belongs to the borrower.
     *
     * @param  array{sold_on: string, price: float|string, costs?: float|string|null, payment_method: string, buyer?: string|null, reason: string, quantity?: float|string|null}  $data
     */
    public function sell(Collateral $item, Loan $loan, array $data, int $userId): CollateralSale
    {
        return DB::transaction(function () use ($item, $loan, $data, $userId): CollateralSale {
            $item = Collateral::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($problem = $this->whyNotSell($item, $loan)) {
                throw new \DomainException($problem);
            }
            $item = $this->part($item, isset($data['quantity']) ? (float) $data['quantity'] : null);
            unset($data['quantity']);
            $net = round((float) $data['price'] - (float) ($data['costs'] ?? 0));
            if ($net <= 0) {
                throw new \DomainException('The costs take all the money of the sale.');
            }
            $day = Carbon::parse($data['sold_on']);
            $repayments = app(RepaymentService::class);
            $recoveries = app(Recoveries::class);
            $isLost = $loan->status === 'Written_Off';
            $toLoan = min($net, $isLost ? $recoveries->left($loan) : $repayments->payoffAmount($loan, $day));
            $note = 'Sale of '.$item->label();
            $payment = match (true) {
                $toLoan <= 0 => null,
                $isLost => $recoveries->record($loan, $toLoan, $day, $data['payment_method'], $note, $userId),
                default => $repayments->record($loan, $toLoan, $day, $data['payment_method'], $note, $userId),
            };

            $sale = CollateralSale::create([
                'institution_id' => $loan->institution_id, 'collateral_id' => $item->id, 'loan_id' => $loan->id, ...$data, 'costs' => $data['costs'] ?? 0, 'to_loan' => $toLoan, 'surplus' => $net - $toLoan,
                'loan_repayment_id' => $isLost ? null : $payment?->id, 'loan_recovery_id' => $isLost ? $payment?->id : null, 'created_by' => $userId,
            ]);
            if ($sale->surplus > 0) {
                $this->journals->post($this->journals->collateralSurplus($loan, $sale));
            }
            $item->update(['status' => 'Sold', 'sold_on' => $data['sold_on']]);
            AuditLog::record('SELL', $loan, $loan->loan_no, $note.' for TZS '.number_format((float) $data['price']).': TZS '.number_format($toLoan).' to the loan, TZS '.number_format((float) $sale->surplus).' to the borrower');
            $item->securedLoans()->each(fn (Loan $one) => $this->look($one->refresh()));

            return $sale;
        });
    }

    public function undoSale(CollateralSale $sale, string $reason, int $userId): void
    {
        DB::transaction(function () use ($sale, $reason, $userId): void {
            $sale = CollateralSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->reversed_at) {
                throw new \DomainException('This sale has already been reversed.');
            }
            $sale->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            if ($sale->surplus > 0) {
                if (app(ClientRefunds::class)->owed($sale->loan) < 0) {
                    throw new \DomainException('The money above the loan was already given to the borrower. Reverse that first.');
                }
                if ($journal = $this->journals->existing('collateral_sale', $sale->id)) {
                    $this->journals->post($this->journals->reversal($journal, 'collateral_sale_reversal', $sale->id, $reason, $userId));
                }
            }
            if ($sale->repayment && ! $sale->repayment->reversed_at) {
                app(RepaymentService::class)->reverse($sale->repayment, $reason, $userId);
            }
            if ($sale->recovery && ! $sale->recovery->reversed_at) {
                app(Recoveries::class)->reverse($sale->recovery, $reason, $userId);
            }
            $sale->collateral->update(['status' => 'Active', 'sold_on' => null]);
            AuditLog::record('REVERSE', $sale->loan, $sale->loan->loan_no, 'Reversed the sale of '.$sale->collateral->description.': '.$reason);
        });
    }
}
