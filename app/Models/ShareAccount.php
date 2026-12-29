<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The shares of one member. */
class ShareAccount extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<ShareProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(ShareProduct::class, 'share_product_id');
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<SavingsAccount, $this> */
    public function savingsAccount(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<ShareMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(ShareMovement::class);
    }

    /** @return HasMany<DividendLine, $this> */
    public function dividendLines(): HasMany
    {
        return $this->hasMany(DividendLine::class);
    }
}
