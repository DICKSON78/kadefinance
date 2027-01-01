<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money handed to the revenue authority for one tax and one month, quarter or year. */
class TaxPayment extends Model
{
    protected $guarded = ['id'];

    /** Only VAT has something to set against it. */
    protected $attributes = ['input_used' => 0];

    protected $casts = ['amount' => 'float', 'input_used' => 'float', 'paid_on' => 'date', 'reversed_at' => 'datetime'];

    /** @return HasMany<WithheldTax, $this> */
    public function withheld(): HasMany
    {
        return $this->hasMany(WithheldTax::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('reversed_at');
    }
}
