<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Policy;
use App\Models\Insurance\PolicyItem;
use App\Models\Insurance\Product;
use App\Models\Insurance\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Works out premium: what a cover costs, its taxes, and how much of it is earned on a day. */
class Rating
{
    /**
     * Price of a cover before taxes. Rates are for the product's own period, so a shorter or
     * longer cover pays by the month, never less than the minimum premium.
     *
     * @param  iterable<PolicyItem|array{sum_insured: float|string, rate: float|string}>  $items
     */
    public function premium(Product $product, iterable $items, int $months): float
    {
        $full = 0.0;
        foreach ($items as $item) {
            $full += round((float) $item['sum_insured'] * (float) $item['rate'] / 100, 2);
        }

        return round(max($full * $months / max(1, $product->period_months), (float) $product->min_premium), 2);
    }

    /**
     * Taxes and commission on an amount of premium, which is below zero for a credit note.
     *
     * @return array{premium: float, vat: float, levy: float, stamp_duty: float, total: float, commission: float}
     */
    public function charges(Policy $policy, float $premium, bool $withStamp = false): array
    {
        $vat = round($premium * (float) $policy->vat_rate / 100, 2);
        $levy = round($premium * (float) $policy->levy_rate / 100, 2);
        $stamp = $withStamp ? (float) $policy->stamp_duty : 0.0;

        return [
            'premium' => round($premium, 2), 'vat' => $vat, 'levy' => $levy, 'stamp_duty' => $stamp,
            'total' => round($premium + $vat + $levy + $stamp, 2),
            'commission' => $policy->intermediary_id ? round($premium * (float) $policy->commission_rate / 100, 2) : 0.0,
        ];
    }

    /**
     * Why an underwriter may not accept this alone. An empty list means it can be issued.
     *
     * @param  array{outside: float, lapsed: string|null}  $reinsurance
     * @return list<string>
     */
    public function referralReasons(Policy $policy, array $reinsurance): array
    {
        $product = $policy->product;
        $reasons = [];

        if ($product->authority_limit !== null && (float) $policy->sum_insured > (float) $product->authority_limit) {
            $reasons[] = 'Sum insured is above the limit of TZS '.number_format((float) $product->authority_limit);
        }
        $below = $policy->items->filter(fn (PolicyItem $item) => (float) $item->rate < (float) $product->rate)->count();
        if ($below > 0) {
            $reasons[] = 'Rate is below the product rate of '.self::percent($product->rate)." on {$below} ".($below === 1 ? 'item' : 'items');
        }
        if ($policy->intermediary?->licenceExpired()) {
            $reasons[] = "The licence of {$policy->intermediary->name} has expired";
        }
        if ($reinsurance['lapsed'] !== null) {
            $reasons[] = 'No treaty covers the start date, the last one ended on '.Carbon::parse($reinsurance['lapsed'])->format('d M Y');
        }
        if ($reinsurance['outside'] > 0) {
            $reasons[] = 'TZS '.number_format($reinsurance['outside']).' is above the surplus treaties and stays with the company';
        }

        return $reasons;
    }

    public static function percent(float|string|null $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 4), '0'), '.').'%';
    }

    /** The part (0 to 1) of a period still ahead at the end of a day. Every day earns the same. */
    public static function unexpired(CarbonInterface $from, CarbonInterface $to, CarbonInterface $day): float
    {
        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $left = (int) $day->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());

        return max(0, min(1, $left / max(1, $days)));
    }

    /** Premium of a policy that is not earned at the end of a day. */
    public function unearned(Policy $policy, CarbonInterface $day): float
    {
        return round((float) $policy->transactions->sum(
            fn (Transaction $row) => (float) $row->premium * self::unexpired($row->effective_from, $row->effective_to, $day)
        ), 2);
    }
}
