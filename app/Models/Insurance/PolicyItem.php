<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing or person a policy covers. */
class PolicyItem extends Model
{
    protected $table = 'ins_policy_items';

    protected $guarded = ['id'];

    protected $casts = [
        'sum_insured' => 'decimal:2',
        'rate' => 'decimal:4',
        'added_on' => 'date',
        'removed_on' => 'date',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function coveredOn(string $date): bool
    {
        return ($this->added_on === null || $this->added_on->toDateString() <= $date)
            && ($this->removed_on === null || $this->removed_on->toDateString() > $date);
    }
}
