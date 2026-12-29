<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tax kept back from the interest of one saver, until it is handed over. */
class InterestTax extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['withheld_on' => 'date'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
