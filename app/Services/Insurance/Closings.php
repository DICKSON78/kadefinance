<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Cession;
use App\Models\Insurance\Closing;
use App\Models\Insurance\Transaction;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Month-end reserves. Premium is income day by day, so what belongs to days ahead is held
 * back; losses that happened but are not reported yet are set aside from earned premium.
 */
class Closings
{
    public function __construct(private Books $books) {}

    /** @return array{unearned: float, ceded_unearned: float, deferred_commission: float, deferred_ceded_commission: float, ibnr: float} */
    public function levels(int $institutionId, CarbonImmutable $day): array
    {
        $levels = ['unearned' => 0.0, 'ceded_unearned' => 0.0, 'deferred_commission' => 0.0, 'deferred_ceded_commission' => 0.0, 'ibnr' => 0.0];
        $yearAgo = $day->subYearNoOverflow();

        foreach ($this->transactions($institutionId, $day) as $row) {
            $left = $this->unexpired($row, $day);
            $levels['unearned'] += (float) $row->premium * $left;
            $levels['deferred_commission'] += (float) $row->commission * $left;

            $own = (float) $row->premium - (float) $row->cessions->sum('premium');
            $earned = max(0, Rating::unexpired($row->effective_from, $row->effective_to, $yearAgo) - $left);
            $levels['ibnr'] += $own * $earned * (float) $row->policy->product->ibnr_rate / 100;

            foreach ($row->cessions as $cession) {
                $levels['ceded_unearned'] += (float) $cession->premium * $left;
                $levels['deferred_ceded_commission'] += (float) $cession->commission * $left;
            }
        }
        // Excess of loss premium is paid for the treaty's own period.
        foreach (Cession::where('institution_id', $institutionId)->whereNull('transaction_id')->whereDate('booked_on', '<=', $day)->get() as $cession) {
            $levels['ceded_unearned'] += (float) $cession->premium * Rating::unexpired($cession->effective_from, $cession->effective_to, $day);
        }
        $levels['ibnr'] = max(0, $levels['ibnr']);

        return array_map(fn (float $amount) => round($amount, 2), $levels);
    }

    /** Close a month: post how the reserves changed since the month closed before it. */
    public function close(CarbonImmutable $month): Closing
    {
        $day = $month->endOfMonth()->startOfDay();

        return DB::transaction(function () use ($day) {
            $institutionId = Tenant::currentId();
            $previous = Closing::where('institution_id', $institutionId)->orderByDesc('closed_to')->lockForUpdate()->first();
            if ($previous && $previous->closed_to->gte($day)) {
                throw ValidationException::withMessages(['month' => 'Reserves are already closed up to '.$previous->closed_to->format('F Y').'. Later changes go into the next month.']);
            }

            $closing = Closing::create(['institution_id' => $institutionId, 'closed_to' => $day, 'created_by' => Auth::id()] + $this->levels($institutionId, $day));
            $this->books->closing($closing, $previous);

            return $closing;
        });
    }

    /**
     * Written and earned premium, commission and reinsurance of a period, by any key of a debit or credit note.
     *
     * @param  callable(Transaction): string  $by
     * @return Collection<string, array{policies: int, written: float, earned: float, ceded: float, ceded_earned: float, commission: float}>
     */
    public function premiumBy(int $institutionId, CarbonImmutable $from, CarbonImmutable $to, callable $by): Collection
    {
        $before = $from->subDay();
        $rows = [];

        foreach ($this->transactions($institutionId, $to) as $row) {
            $inPeriod = $row->booked_on->gte($from);
            $earned = $this->unexpired($row, $before) - $this->unexpired($row, $to);
            if (! $inPeriod && abs($earned) < 1e-9) {
                continue;
            }
            // A note written in the period counts from the day its cover starts, even when that lies before.
            if ($inPeriod) {
                $earned = 1 - $this->unexpired($row, $to);
            }
            $key = $by($row);
            $rows[$key] ??= ['policies' => [], 'written' => 0.0, 'earned' => 0.0, 'ceded' => 0.0, 'ceded_earned' => 0.0, 'commission' => 0.0];
            $ceded = (float) $row->cessions->sum('premium');
            $rows[$key]['earned'] += (float) $row->premium * $earned;
            $rows[$key]['ceded_earned'] += $ceded * $earned;
            if ($inPeriod) {
                $rows[$key]['policies'][$row->policy_id] = true;
                $rows[$key]['written'] += (float) $row->premium;
                $rows[$key]['ceded'] += $ceded;
                $rows[$key]['commission'] += (float) $row->commission;
            }
        }

        return collect($rows)->map(fn (array $row) => ['policies' => count($row['policies'])] + array_map(fn ($value) => is_array($value) ? 0 : round($value, 2), $row));
    }

    /** @return Collection<int, Transaction> */
    private function transactions(int $institutionId, CarbonImmutable $day): Collection
    {
        return Transaction::where('institution_id', $institutionId)->whereDate('booked_on', '<=', $day)
            ->with(['cessions', 'policy.product', 'policy.customer.region', 'policy.branch', 'policy.intermediary'])->get()->toBase();
    }

    /** A policy that was cancelled has no days ahead, whether premium was given back or not. */
    private function unexpired(Transaction $row, CarbonImmutable $day): float
    {
        $ended = $row->policy->cancelled_on;

        return $ended && $ended->lte($day) ? 0.0 : Rating::unexpired($row->effective_from, $row->effective_to, $day);
    }
}
