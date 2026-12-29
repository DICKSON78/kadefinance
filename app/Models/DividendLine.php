<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of one member in a dividend. */
class DividendLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_on' => 'date'];

    public function net(): float
    {
        return round($this->amount - $this->tax, 2);
    }

    /** @return BelongsTo<Dividend, $this> */
    public function dividend(): BelongsTo
    {
        return $this->belongsTo(Dividend::class);
    }

    /** @return BelongsTo<ShareAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ShareAccount::class, 'share_account_id');
    }
}
