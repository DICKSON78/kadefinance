<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A loan whose collateral is worth less than it must be, and the day by which that has to be put right. */
class CollateralShortfall extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['found_on' => 'date', 'cure_by' => 'date', 'cured_on' => 'date'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
