<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of share that members can own. */
class ShareProduct extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['dividends_for_inactive' => 'boolean', 'keep_while_loan' => 'boolean', 'is_active' => 'boolean', 'buy_fee_pct' => 'float', 'sell_fee_pct' => 'float'];

    /** @return HasMany<SharePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(SharePrice::class);
    }

    /** @return HasMany<ShareAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(ShareAccount::class);
    }

    /** The price of one share on a day; null before the first price. */
    public function priceOn(CarbonInterface $day): ?float
    {
        $price = $this->prices->filter(fn (SharePrice $row) => $row->starts_on->lte($day))->sortBy('starts_on')->last();

        return $price ? (float) $price->price : null;
    }
}
