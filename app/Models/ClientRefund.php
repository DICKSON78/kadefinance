<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money given back to a borrower who paid more than was owed. */
class ClientRefund extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'reversed_at' => 'datetime', 'from_insurance' => 'boolean', 'premium_part' => 'decimal:2'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function savingsTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingsTransaction::class);
    }
}
