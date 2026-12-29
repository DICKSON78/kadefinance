<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that leaves a savings account by itself, for a loan or for another account. */
class StandingOrder extends Model
{
    /** Whenever an installment of the loan is due. */
    public const WHEN_DUE = 'due';

    public const EVERY = ['due' => 'When an installment is due', 'week' => 'Every week', 'month' => 'Every month'];

    protected $guarded = ['id'];

    protected $casts = ['next_on' => 'date', 'ends_on' => 'date', 'last_on' => 'date', 'last_failed' => 'boolean', 'stopped_at' => 'datetime', 'amount' => 'decimal:2'];

    /** @param  Builder<self>  $query */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('stopped_at'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class, 'to_account_id');
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
