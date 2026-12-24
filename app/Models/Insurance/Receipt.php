<?php

namespace App\Models\Insurance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Premium received from the insured, or given back. */
class Receipt extends Model
{
    protected $table = 'ins_receipts';

    protected $guarded = ['id'];

    protected $casts = [
        'received_on' => 'date',
        'amount' => 'decimal:2',
        'reversed_at' => 'datetime',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Receipts add to what was paid, refunds take away. */
    public function signedAmount(): float
    {
        return ($this->kind === 'Refund' ? -1 : 1) * (float) $this->amount;
    }
}
