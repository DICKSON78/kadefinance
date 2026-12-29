<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that came in on a loan after it was written off. It is income, and never touches the closed schedule. */
class LoanRecovery extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'partner_amount' => 'decimal:2', 'reversed_at' => 'datetime'];

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('reversed_at'));
    }

    public function savingsTransaction(): BelongsTo
    {
        return $this->belongsTo(SavingsTransaction::class);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
