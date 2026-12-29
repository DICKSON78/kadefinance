<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shares that a member bought or gave back. */
class ShareMovement extends Model
{
    protected $guarded = ['id'];

    public const BUY = 'Bought';

    public const SELL = 'Sold';

    protected $casts = ['moved_on' => 'date', 'reversed_at' => 'datetime'];

    /** @return BelongsTo<ShareAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ShareAccount::class, 'share_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
