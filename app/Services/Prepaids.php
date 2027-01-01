<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\PrepaidCost;
use App\Models\PrepaidRelease;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What was paid ahead becomes a cost month by month. */
class Prepaids
{
    public function __construct(private readonly JournalPoster $journals) {}

    public function releaseAll(int $institutionId, CarbonImmutable $until, ?int $userId): float
    {
        return round(PrepaidCost::where('institution_id', $institutionId)->whereNull('stopped_at')->get()->sum(fn (PrepaidCost $cost) => $this->release($cost, $until, $userId)), 2);
    }

    /** Every month up to the given one that is not a cost yet. */
    public function release(PrepaidCost $cost, CarbonImmutable $until, ?int $userId): float
    {
        return DB::transaction(function () use ($cost, $until, $userId): float {
            $cost = PrepaidCost::withoutGlobalScopes()->whereKey($cost->id)->lockForUpdate()->firstOrFail();
            $due = $cost->due($until);
            foreach ($due as $month => $amount) {
                $release = $cost->releases()->create(['institution_id' => $cost->institution_id, 'month' => $month, 'amount' => $amount, 'created_by' => $userId]);
                $end = CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth();
                $this->journals->post($this->journals->prepaidRelease($release, AccountingPeriod::openDay($cost->institution_id, min($end, CarbonImmutable::today()))));
            }

            return round(array_sum($due), 2);
        });
    }

    /** The payment was taken back, so the months already counted are taken back too. */
    public function stop(string $source, int $sourceId, string $reason, ?int $userId): void
    {
        $cost = PrepaidCost::withoutGlobalScopes()->where('source', $source)->where('source_id', $sourceId)->whereNull('stopped_at')->lockForUpdate()->first();
        $cost?->releases()->get()->each(fn (PrepaidRelease $release) => $this->journals->undo('prepaid_release', $release->id, $reason, $userId));
        $cost?->update(['stopped_at' => now()]);
    }
}
