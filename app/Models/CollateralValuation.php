<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an item was worth on a day. */
class CollateralValuation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['valued_on' => 'date', 'cure_by' => 'date', 'cured_on' => 'date'];

    public function collateral(): BelongsTo
    {
        return $this->belongsTo(Collateral::class);
    }
}
