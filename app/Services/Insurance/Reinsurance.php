<?php

namespace App\Services\Insurance;

use App\Models\Insurance\Cession;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimCession;
use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\ClaimShare;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Reinsurer;
use App\Models\Insurance\Settlement;
use App\Models\Insurance\Transaction;
use App\Models\Insurance\Treaty;
use App\Models\Insurance\TreatyShare;
use Illuminate\Support\Collection;

/**
 * Shares risk with reinsurers. Facultative cover comes first, then surplus treaties, then quota
 * shares on what is left. Excess of loss pays on claims, after the other shares.
 *
 * @phpstan-type Part array{treaty_id: int|null, reinsurer_id: int, kind: string, share: float, commission_rate: float}
 */
class Reinsurance
{
    /**
     * Who takes how much of a policy. Shares are parts (0 to 1) of the whole risk.
     *
     * @return array{parts: list<Part>, own: float, outside: float, lapsed: string|null}
     */
    public function plan(Policy $policy, ?string $date = null): array
    {
        $date ??= $policy->starts_on->toDateString();
        $sum = (float) $policy->sum_insured;
        $parts = [];
        $left = 1.0;

        if ($policy->fac_reinsurer_id && (float) $policy->fac_rate > 0) {
            $share = min(1, (float) $policy->fac_rate / 100);
            $parts[] = [
                'treaty_id' => null, 'reinsurer_id' => $policy->fac_reinsurer_id, 'kind' => 'Facultative', 'share' => $share, 'commission_rate' => (float) $policy->fac_commission_rate,
            ];
            $left -= $share;
        }

        $treaties = Treaty::where('institution_id', $policy->institution_id)->whereNot('kind', 'Excess of loss')
            ->covering($policy->product->getAttribute('class'), $date)->with('shares')->orderBy('id')->get()->groupBy('kind');

        $line = $sum * $left;
        $surplus = 0.0;
        $highest = null;
        foreach ($treaties->get('Surplus', []) as $treaty) {
            $taken = $line > 0 ? min(max($line - (float) $treaty->retention, 0), (float) $treaty->capacity) / $line : 0.0;
            $taken = min($taken, 1 - $surplus);
            $this->split($parts, $treaty, $left * $taken);
            $surplus += $taken;
            $highest = max($highest ?? 0, (float) $treaty->retention + (float) $treaty->capacity);
        }
        $left *= 1 - $surplus;

        foreach ($treaties->get('Quota share', []) as $treaty) {
            $taken = $left * min(1, (float) $treaty->ceded_rate / 100);
            $this->split($parts, $treaty, $taken);
            $left -= $taken;
        }

        // Treaties used to cover this class but none does on that day: most likely they were not renewed.
        $lapsed = $treaties->isEmpty() ? Treaty::where('institution_id', $policy->institution_id)->whereNot('kind', 'Excess of loss')
            ->where(fn ($any) => $any->whereNull('class')->orWhere('class', $policy->product->getAttribute('class')))
            ->whereDate('ends_on', '<', $date)->max('ends_on') : null;

        return ['lapsed' => $lapsed, 'parts' => $parts, 'own' => max(0, round($left, 8)), 'outside' => $highest === null ? 0.0 : round(max(0, $line - $highest), 2)];
    }

    /** Hand each reinsurer its part of a debit or credit note. */
    public function cede(Policy $policy, Transaction $transaction, float $unearnedBefore = 0): void
    {
        $before = $this->sharesOn($policy, $transaction->effective_from->toDateString(), $transaction->id);
        // A cancelled policy is given back in the shares it was ceded in, whatever the treaties say now.
        $now = $transaction->type === 'Cancellation'
            ? $before->map(fn (Cession $row) => $row->only(['treaty_id', 'reinsurer_id', 'kind', 'share']) + ['commission_rate' => $this->commissionRate($policy, $row->treaty_id)])
            : collect($this->plan($policy)['parts'])->keyBy($this->key(...));

        foreach ($before->keys()->merge($now->keys())->unique() as $key) {
            $old = $before->get($key);
            $new = $now->get($key);
            $share = (float) ($new['share'] ?? 0);
            // The new share also applies to premium charged earlier for days still ahead.
            $premium = round($share * ((float) $transaction->premium + $unearnedBefore) - (float) ($old['share'] ?? 0) * $unearnedBefore, 2);
            $treatyId = $new['treaty_id'] ?? $old['treaty_id'] ?? null;
            $rate = $new['commission_rate'] ?? $this->commissionRate($policy, $treatyId);

            $transaction->cessions()->create([
                'institution_id' => $policy->institution_id, 'treaty_id' => $treatyId, 'reinsurer_id' => $new['reinsurer_id'] ?? $old['reinsurer_id'], 'kind' => $new['kind'] ?? $old['kind'],
                'share' => $share, 'booked_on' => $transaction->booked_on, 'effective_from' => $transaction->effective_from, 'effective_to' => $transaction->effective_to,
                'premium' => $premium, 'commission' => round($premium * $rate / 100, 2),
            ]);
        }
    }

    /** Fix the reinsurers of a claim: whoever carried the policy, and the excess of loss treaties, on the day of the loss. */
    public function attach(Claim $claim): void
    {
        $date = $claim->loss_on->toDateString();
        foreach ($this->sharesOn($claim->policy, $date) as $row) {
            if ($row->share > 0) {
                $claim->shares()->create(['institution_id' => $claim->institution_id] + $row->only(['treaty_id', 'reinsurer_id', 'kind', 'share']));
            }
        }

        $treaties = Treaty::where('institution_id', $claim->institution_id)->where('kind', 'Excess of loss')
            ->covering($claim->policy->product->getAttribute('class'), $date)->with('shares')->get();
        foreach ($treaties as $treaty) {
            foreach ($treaty->shares as $member) {
                $claim->shares()->create([
                    'institution_id' => $claim->institution_id, 'treaty_id' => $treaty->id, 'reinsurer_id' => $member->reinsurer_id, 'kind' => $treaty->kind,
                    'share' => (float) $member->share / 100, 'retention' => $treaty->retention, 'capacity' => $treaty->capacity,
                ]);
            }
        }
        $claim->unsetRelation('shares');
    }

    /** Move every reinsurer's part to where it should be after a claim movement. */
    public function follow(Claim $claim, ClaimMovement $movement): void
    {
        $claim->load(['shares', 'movements']);
        $spent = round($claim->total('Fee') - $claim->total('Recovery'), 2);
        $totals = ['incurred' => round($claim->total('Reserve') + $spent, 2), 'paid' => round($claim->total('Payment') + $spent, 2)];
        $before = ClaimCession::where('claim_id', $claim->id)->toBase()->selectRaw('claim_share_id, SUM(incurred) as incurred, SUM(paid) as paid')->groupBy('claim_share_id')->get()->keyBy('claim_share_id');

        foreach ($claim->shares as $share) {
            $change = [];
            foreach ($totals as $column => $total) {
                $change[$column] = round($this->partOf($claim, $share, $total) - (float) ($before->get($share->id)->{$column} ?? 0), 2);
            }
            if (array_filter($change) !== []) {
                $movement->cessions()->create(['institution_id' => $claim->institution_id, 'claim_id' => $claim->id, 'claim_share_id' => $share->id, 'reinsurer_id' => $share->reinsurer_id] + $change);
            }
        }
    }

    /**
     * Where the company stands with each reinsurer.
     *
     * @return Collection<int, array{reinsurer: Reinsurer, premium: float, commission: float, payable: float, claims: float, outstanding: float, receivable: float}>
     */
    public function accounts(int $institutionId): Collection
    {
        $sum = fn ($query, string $columns): Collection => $query->where('institution_id', $institutionId)->toBase()->selectRaw('reinsurer_id, '.$columns)->groupBy('reinsurer_id')->get()->keyBy('reinsurer_id');
        $ceded = $sum(Cession::query(), 'SUM(premium) as premium, SUM(commission) as commission');
        $claims = $sum(ClaimCession::query(), 'SUM(incurred) as incurred, SUM(paid) as paid');
        $settled = $sum(
            Settlement::whereNotNull('reinsurer_id'),
            "SUM(CASE WHEN type IN ('Paid to reinsurer', 'Set off') THEN amount ELSE 0 END) as paid, SUM(CASE WHEN type IN ('Received from reinsurer', 'Set off') THEN amount ELSE 0 END) as received",
        );

        return Reinsurer::where('institution_id', $institutionId)->orderBy('name')->get()->map(function (Reinsurer $reinsurer) use ($ceded, $claims, $settled) {
            [$c, $l, $s] = [$ceded->get($reinsurer->id), $claims->get($reinsurer->id), $settled->get($reinsurer->id)];
            $premium = round((float) ($c->premium ?? 0), 2);
            $commission = round((float) ($c->commission ?? 0), 2);
            $paid = round((float) ($l->paid ?? 0), 2);

            return [
                'reinsurer' => $reinsurer, 'premium' => $premium, 'commission' => $commission,
                'payable' => round($premium - $commission - (float) ($s->paid ?? 0), 2),
                'claims' => $paid, 'outstanding' => round((float) ($l->incurred ?? 0) - $paid, 2),
                'receivable' => round($paid - (float) ($s->received ?? 0), 2),
            ];
        });
    }

    /** What one reinsurer carries of an amount: a fixed share, or its part of the layer above the retention. */
    private function partOf(Claim $claim, ClaimShare $share, float $total): float
    {
        if ($share->kind !== 'Excess of loss') {
            return round($total * $share->share, 2);
        }
        $own = $total * (1 - (float) $claim->shares->where('kind', '!=', 'Excess of loss')->sum('share'));

        return round(min(max($own - (float) $share->retention, 0), (float) $share->capacity) * $share->share, 2);
    }

    /**
     * The shares in force on a day: those of the last debit or credit note that had started.
     *
     * @return Collection<string, Cession>
     */
    private function sharesOn(Policy $policy, string $date, ?int $before = null): Collection
    {
        $transaction = Transaction::where('policy_id', $policy->id)->whereNot('type', 'Cancellation')->when($before, fn ($query) => $query->where('id', '<', $before))
            ->whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first();

        return $transaction ? $transaction->cessions()->get()->toBase()->keyBy($this->key(...)) : collect();
    }

    private function commissionRate(Policy $policy, ?int $treatyId): float
    {
        return (float) ($treatyId ? Treaty::whereKey($treatyId)->value('commission_rate') : $policy->fac_commission_rate);
    }

    /** @param  list<Part>  $parts */
    private function split(array &$parts, Treaty $treaty, float $share): void
    {
        if ($share <= 0) {
            return;
        }
        foreach ($treaty->shares as $member) {
            /** @var TreatyShare $member */
            $parts[] = [
                'treaty_id' => $treaty->id, 'reinsurer_id' => $member->reinsurer_id, 'kind' => $treaty->kind,
                'share' => round($share * (float) $member->share / 100, 8), 'commission_rate' => (float) $treaty->commission_rate,
            ];
        }
    }

    private function key(mixed $row): string
    {
        return ($row['treaty_id'] ?? 0).'-'.$row['reinsurer_id'];
    }
}
