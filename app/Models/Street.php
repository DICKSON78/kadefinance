<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A mtaa or village on the mainland, a shehia in Zanzibar. */
class Street extends Model
{
    public $timestamps = false;

    protected $fillable = ['ward_id', 'name'];

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }
}
