<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Profit that is shared out among the members, by their shares and the days they held them. */
class Dividend extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'approved_on' => 'date'];

    /** @return BelongsTo<ShareProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(ShareProduct::class, 'share_product_id');
    }

    /** @return HasMany<DividendLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DividendLine::class);
    }
}
