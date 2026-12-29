<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimRule;

/**
 * Asks the company's own questions about a claim before a person decides on it. The rules never pay or
 * refuse by themselves: they say what to look at, and a stop keeps the claim from being approved by mistake.
 */
class ClaimScreening
{
    /**
     * Checks the claim against today's rules and keeps what was found.
     *
     * @return list<array{check: string, action: string, text: string}>
     */
    public function run(Claim $claim): array
    {
        $claim->loadMissing('policy.items', 'policy.instalmentPlan', 'policy.receipts', 'item');
        $rules = ClaimRule::where('is_active', true)->where(fn ($query) => $query->whereNull('product_id')->orWhere('product_id', $claim->policy->product_id))->orderByDesc('action')->orderBy('id')->get();
        $found = $rules->map(fn (ClaimRule $rule): ?array => ($text = $this->ask($rule->check, (float) $rule->value, $claim)) === null ? null : ['check' => $rule->check, 'action' => $rule->action, 'text' => $text])
            ->filter()->values()->all();

        // Without rules nothing was checked, and the claim should not look as if it was.
        $claim->forceFill(['screening' => $rules->isEmpty() ? null : $found, 'screened_at' => $rules->isEmpty() ? null : now()])->save();

        return $found;
    }

    /** @return string|null What was found, or null when there is nothing to say. */
    private function ask(string $check, float $limit, Claim $claim): ?string
    {
        $policy = $claim->policy;
        $amount = (float) ($claim->assessed_amount ?? $claim->estimate);
        $number = fn (float $value): string => number_format($value);

        switch ($check) {
            case 'early':
                $days = (int) $policy->starts_on->diffInDays($claim->loss_on);

                // A renewal goes on from cover the customer already had.
                return $policy->renewed_from_id === null && $days < $limit ? "The loss came {$days} days after the policy started." : null;
            case 'late_report':
                $days = (int) $claim->loss_on->diffInDays($claim->notified_on);

                return $days > $limit ? "The loss was reported {$days} days after it happened." : null;
            case 'premium_unpaid':
                $owed = $policy->overdueOn($claim->loss_on->toDateString());

                return $owed > 0 ? 'TZS '.$number($owed).' of premium was late on the day of the loss.' : null;
            case 'amount':
                return $amount >= $limit ? 'The claim is TZS '.$number($amount).'.' : null;
            case 'share_insured':
                $insured = (float) ($claim->item?->sum_insured ?? $policy->sum_insured);
                $share = $insured > 0 ? $amount / $insured * 100 : 0;

                return $share >= $limit ? 'The claim is '.round($share).'% of the sum insured.' : null;
            case 'repeat':
                $others = Claim::whereKeyNot($claim->id)->whereHas('policy', fn ($query) => $query->where('customer_id', $policy->customer_id))
                    ->whereDate('loss_on', '>', $claim->loss_on->copy()->subYear())->whereDate('loss_on', '<=', $claim->loss_on)->count();

                return $others >= $limit ? "The customer has {$others} other ".($others === 1 ? 'claim' : 'claims').' in the last 12 months.' : null;
            case 'twin':
                $twin = Claim::whereKeyNot($claim->id)->where('policy_id', $policy->id)
                    ->whereBetween('loss_on', [$claim->loss_on->copy()->subDays((int) $limit)->toDateString(), $claim->loss_on->copy()->addDays((int) $limit)->endOfDay()])->first();

                return $twin ? "{$twin->claim_no} on the same policy is for {$twin->loss_on->format('d M Y')}." : null;
            case 'documents':
                $count = $claim->documents()->count();

                return $count < $limit ? "{$count} of {$number($limit)} documents are attached." : null;
        }

        return null;
    }
}
