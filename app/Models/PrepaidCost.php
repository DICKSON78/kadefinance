<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Rent, insurance or a licence paid ahead: an asset at first, then a cost of each month it covers. */
class PrepaidCost extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'months' => 'integer', 'starts_on' => 'date', 'stopped_at' => 'datetime'];

    /** @return BelongsTo<Coa, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<PrepaidRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(PrepaidRelease::class);
    }

    public function left(): float
    {
        return $this->stopped_at ? 0.0 : round($this->amount - (float) ($this->releases_sum_amount ?? $this->releases()->sum('amount')), 2);
    }

    /** @return array<string, float> "2027-01" => amount, for the months up to the given one that are not a cost yet. */
    public function due(CarbonImmutable $until): array
    {
        if ($this->stopped_at) {
            return [];
        }
        $done = $this->releases()->pluck('amount', 'month');
        $part = round($this->amount / $this->months, 2);
        $due = [];
        for ($i = 0; $i < $this->months; $i++) {
            $month = $this->starts_on->toImmutable()->startOfMonth()->addMonths($i);
            if ($month <= $until && ! $done->has($month->format('Y-m'))) {
                // The last month takes the cents that rounding left over.
                $due[$month->format('Y-m')] = $i === $this->months - 1 ? round($this->amount - $part * ($this->months - 1), 2) : $part;
            }
        }

        return $due;
    }
}
