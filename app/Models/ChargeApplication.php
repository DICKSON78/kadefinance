<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One charge on one loan or savings account: `Pending` until the loan is paid out, then `Collected`. One on savings may first be `Due`. */
class ChargeApplication extends Model
{
    public const DUE = 'Due';

    protected $fillable = [
        'institution_id', 'charge_id', 'reference_type', 'reference_id', 'amount',
        'payment_method', 'collected_at', 'status', 'created_by',
        'period', 'due_on', 'waive_reason', 'waived_by', 'savings_transaction_id',
    ];

    protected $casts = ['collected_at' => 'datetime', 'due_on' => 'date'];

    /** @return BelongsTo<Charge, $this> */
    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }
}
