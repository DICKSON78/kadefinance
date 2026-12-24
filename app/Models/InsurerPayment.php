<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsurerPayment extends Model
{
    protected $fillable = ['institution_id', 'insurer_id', 'amount', 'paid_on', 'payment_method', 'reference', 'created_by'];

    protected $casts = ['paid_on' => 'date'];

    /** @return BelongsTo<Insurer, $this> */
    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }
}
