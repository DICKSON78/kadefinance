<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrepaidRelease extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float'];

    /** @return BelongsTo<PrepaidCost, $this> */
    public function cost(): BelongsTo
    {
        return $this->belongsTo(PrepaidCost::class, 'prepaid_cost_id');
    }
}
