<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An item sold to pay a loan. What is left after the costs and the loan belongs to the borrower. */
class CollateralSale extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sold_on' => 'date', 'price' => 'decimal:2', 'costs' => 'decimal:2', 'to_loan' => 'decimal:2', 'surplus' => 'decimal:2', 'reversed_at' => 'datetime'];

    public function collateral(): BelongsTo
    {
        return $this->belongsTo(Collateral::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function repayment(): BelongsTo
    {
        return $this->belongsTo(LoanRepayment::class, 'loan_repayment_id');
    }

    public function recovery(): BelongsTo
    {
        return $this->belongsTo(LoanRecovery::class, 'loan_recovery_id');
    }
}
