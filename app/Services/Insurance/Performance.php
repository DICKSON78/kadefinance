<?php

namespace App\Services\Insurance;

use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\Transaction;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Support\Collection;

/** Premium against claims for a period: what was written, what was earned and how much of it went to losses. */
class Performance
{
    /** What the figures can be split by. */
    public const SPLITS = ['class' => 'Class of business', 'product' => 'Product', 'branch' => 'Branch', 'region' => 'Region', 'channel' => 'Agent or broker', 'gender' => 'Customer'];

    public function __construct(private Closings $closings) {}

    /** @return Collection<string, array<string, float|int|null>> */
    public function by(string $split, ReportPeriod $period): Collection
    {
        $id = (int) Tenant::currentId();
        $key = fn ($policy): string => match ($split) {
            'product' => $policy->product->name,
            'branch' => $policy->branch?->name ?? 'No branch',
            'region' => $policy->customer->region?->name ?? 'Not recorded',
            'channel' => $policy->intermediary?->name ?? 'Direct',
            'gender' => $policy->customer->kind === 'Company' ? 'Companies' : ['Female' => 'Women', 'Male' => 'Men'][$policy->customer->gender] ?? 'Not recorded',
            default => $policy->product->getAttribute('class'),
        };
        $premium = $this->closings->premiumBy($id, $period->start, $period->end, fn (Transaction $row) => $key($row->policy));

        $claims = [];
        $movements = ClaimMovement::where('institution_id', $id)->whereDate('moved_on', '>=', $period->start)->whereDate('moved_on', '<=', $period->end)
            ->with(['cessions', 'claim.policy.product', 'claim.policy.branch', 'claim.policy.customer.region', 'claim.policy.intermediary'])->get();
        foreach ($movements as $row) {
            $name = $key($row->claim->policy);
            $claims[$name] ??= ['claims' => [], 'incurred' => 0.0, 'recovered' => 0.0, 'paid' => 0.0];
            $claims[$name]['claims'][$row->claim_id] = true;
            $claims[$name]['incurred'] += match ($row->type) {
                'Reserve', 'Fee' => (float) $row->amount,
                'Recovery' => -(float) $row->amount,
                default => 0.0,
            };
            $claims[$name]['paid'] += $row->type === 'Payment' ? (float) $row->amount : 0.0;
            $claims[$name]['recovered'] += (float) $row->cessions->sum('incurred');
        }

        return $premium->keys()->merge(array_keys($claims))->unique()->mapWithKeys(function (string $name) use ($premium, $claims) {
            $row = $premium->get($name, ['policies' => 0, 'written' => 0.0, 'earned' => 0.0, 'ceded' => 0.0, 'ceded_earned' => 0.0, 'commission' => 0.0]);
            $loss = $claims[$name] ?? ['claims' => [], 'incurred' => 0.0, 'recovered' => 0.0, 'paid' => 0.0];

            return [$name => self::ratios($row + ['claims' => count($loss['claims'])] + $loss)];
        })->sortByDesc('written');
    }

    /** @return array<string, float|int|null> */
    public function totals(ReportPeriod $period, ?Collection $rows = null): array
    {
        $rows ??= $this->by('class', $period);
        $columns = ['policies', 'written', 'earned', 'ceded', 'ceded_earned', 'commission', 'claims', 'incurred', 'recovered', 'paid'];

        return self::ratios(collect($columns)->mapWithKeys(fn (string $column) => [$column => $rows->sum($column)])->all());
    }

    /**
     * Loss ratio before and after reinsurance. Empty when nothing was earned.
     *
     * @param  array<string, float|int>  $row
     * @return array<string, float|int|null>
     */
    private static function ratios(array $row): array
    {
        $own = $row['earned'] - $row['ceded_earned'];
        $ratio = fn (float $loss, float $earned): ?float => $earned > 0 ? round($loss / $earned * 100, 1) : null;

        return $row + ['loss_ratio' => $ratio($row['incurred'], $row['earned']), 'net_loss_ratio' => $ratio($row['incurred'] - $row['recovered'], $own)];
    }
}
