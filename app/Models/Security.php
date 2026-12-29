<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Shares, bonds or fund units that a borrower can put up. */
class Security extends Model
{
    public const KINDS = ['Shares' => 'Shares', 'Bonds' => 'Bonds', 'Fund' => 'Fund units'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'lent_share' => 'float', 'price_days' => 'integer'];

    public function prices(): HasMany
    {
        return $this->hasMany(SecurityPrice::class);
    }

    public function latestPrice(): HasOne
    {
        return $this->hasOne(SecurityPrice::class)->ofMany('priced_on', 'max');
    }

    public function collaterals(): HasMany
    {
        return $this->hasMany(Collateral::class);
    }
}
