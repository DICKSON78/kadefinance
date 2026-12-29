<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A year whose profit or loss became part of what the institution owns. */
class YearClosing extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['profit' => 'float', 'to_reserve' => 'float', 'reopened_at' => 'datetime'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
