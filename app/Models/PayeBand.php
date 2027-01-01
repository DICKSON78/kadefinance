<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** One step of the tax on salaries. All steps that start on the same day belong together; without a day they are the first ones. */
class PayeBand extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'band_from', 'band_to', 'rate_pct', 'description', 'starts_on',
    ];

    protected $casts = [
        'band_from' => 'decimal:2',
        'band_to' => 'decimal:2',
        'rate_pct' => 'decimal:2',
        'starts_on' => 'date',
    ];

    /**
     * The steps in force in a month: the newest set that had begun.
     *
     * @param  Collection<int, self>  $bands
     * @return Collection<int, self>
     */
    public static function inMonth(Collection $bands, string $month): Collection
    {
        $sets = $bands->groupBy(fn (self $band) => (string) $band->starts_on?->toDateString());

        return $sets->get((string) $sets->keys()->filter(fn (string $from) => $from <= $month.'-01')->max(), collect())->sortBy(fn (self $band) => (float) $band->band_from)->values();
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
