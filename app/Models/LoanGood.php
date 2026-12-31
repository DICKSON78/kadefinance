<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing a borrower takes on a loan of goods. */
class LoanGood extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'delivered_on' => 'date'];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    /** @return BelongsTo<Collateral, $this> */
    public function collateral(): BelongsTo
    {
        return $this->belongsTo(Collateral::class);
    }

    public function total(): float
    {
        return round($this->quantity * $this->unit_price, 2);
    }
}
