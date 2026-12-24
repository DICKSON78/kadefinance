<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A debit or credit note: premium charged or given back, with its taxes and commission. */
class Transaction extends Model
{
    protected $table = 'ins_transactions';

    protected $guarded = ['id'];

    protected $casts = [
        'booked_on' => 'date',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'sum_insured_change' => 'decimal:2',
        'premium' => 'decimal:2',
        'vat' => 'decimal:2',
        'levy' => 'decimal:2',
        'stamp_duty' => 'decimal:2',
        'total' => 'decimal:2',
        'commission' => 'decimal:2',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function cessions(): HasMany
    {
        return $this->hasMany(Cession::class, 'transaction_id');
    }
}
