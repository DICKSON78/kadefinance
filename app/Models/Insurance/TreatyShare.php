<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One reinsurer in a treaty and its part of it. */
class TreatyShare extends Model
{
    protected $table = 'ins_treaty_shares';

    protected $guarded = ['id'];

    protected $casts = [
        'share' => 'decimal:4',
    ];

    public function treaty(): BelongsTo
    {
        return $this->belongsTo(Treaty::class);
    }

    public function reinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class);
    }
}
