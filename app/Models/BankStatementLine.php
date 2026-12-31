<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One movement as the bank saw it, and the lines of our books that are the same movement. */
class BankStatementLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['happened_on' => 'date', 'amount' => 'float', 'balance' => 'float'];

    /** @return BelongsTo<BankStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /** @return HasMany<BankMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(BankMatch::class);
    }
}
