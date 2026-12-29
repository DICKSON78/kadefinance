<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OriginatorPayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_on' => 'date', 'reversed_at' => 'datetime'];

    public function originator(): BelongsTo
    {
        return $this->belongsTo(Originator::class);
    }
}
