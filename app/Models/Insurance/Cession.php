<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Premium handed to a reinsurer, and the commission it gives back. */
class Cession extends Model
{
    protected $table = 'ins_cessions';

    protected $guarded = ['id'];

    protected $casts = [
        'share' => 'float',
        'booked_on' => 'date',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'premium' => 'decimal:2',
        'commission' => 'decimal:2',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function treaty(): BelongsTo
    {
        return $this->belongsTo(Treaty::class);
    }

    public function reinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class);
    }
}
