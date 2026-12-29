<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One part of a loan that is not paid out at once. */
class LoanPayout extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['planned_on' => 'date', 'paid_on' => 'date', 'amount' => 'decimal:2'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(LoanAdjustment::class, 'loan_adjustment_id');
    }
}
