<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing or person a policy covers. */
class PolicyItem extends Model
{
    /** What tells one vehicle from another, kept when a cover is changed or renewed. */
    public const VEHICLE = ['chassis', 'make', 'model', 'made_in'];

    /** What the authority's system gives for one period of cover. */
    public const PAPERS = ['sticker_no', 'cover_note_no'];

    protected $table = 'ins_policy_items';

    protected $guarded = ['id'];

    protected $casts = [
        'sum_insured' => 'decimal:2',
        'rate' => 'decimal:4',
        'made_in' => 'integer',
        'added_on' => 'date',
        'removed_on' => 'date',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    /** Make, model and year in one line, or nothing when none was written. */
    public function vehicle(): string
    {
        return trim(implode(' ', array_filter([$this->make, $this->model, $this->made_in])));
    }

    /** Plates and chassis numbers are typed with and without spaces. */
    public static function plain(?string $number): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    }

    public function coveredOn(string $date): bool
    {
        return ($this->added_on === null || $this->added_on->toDateString() <= $date)
            && ($this->removed_on === null || $this->removed_on->toDateString() > $date);
    }
}
