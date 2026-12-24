<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kata on the mainland, a wadi in Zanzibar. */
class Ward extends Model
{
    public $timestamps = false;

    protected $fillable = ['district_id', 'name', 'postcode'];

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function streets(): HasMany
    {
        return $this->hasMany(Street::class);
    }
}
