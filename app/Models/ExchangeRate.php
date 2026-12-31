<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How many shillings one unit of a currency is worth, from a day on. */
class ExchangeRate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'rate' => 'float', 'gain' => 'float'];

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
