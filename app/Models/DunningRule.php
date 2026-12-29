<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What is sent to a late borrower, from which day, and how often. */
class DunningRule extends Model
{
    public const CHANNELS = ['sms' => 'SMS', 'email' => 'Email', 'both' => 'SMS and email', 'staff' => 'Tell the staff member only'];

    protected $fillable = ['institution_id', 'name', 'loan_product_id', 'from_days', 'to_days', 'every_days', 'channel', 'message', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return BelongsTo<LoanProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }
}
