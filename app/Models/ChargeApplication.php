<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One charge on one loan or savings account: `Pending` until the loan is paid out, then `Collected`. */
class ChargeApplication extends Model
{
    protected $fillable = [
        'institution_id', 'charge_id', 'reference_type', 'reference_id', 'amount',
        'payment_method', 'collected_at', 'status', 'created_by',
    ];

    protected $casts = ['collected_at' => 'datetime'];

    /** @return BelongsTo<Charge, $this> */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }
}
