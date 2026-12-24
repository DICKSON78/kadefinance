<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one claim movement changed for one reinsurer. */
class ClaimCession extends Model
{
    protected $table = 'ins_claim_cessions';

    protected $guarded = ['id'];

    protected $casts = [
        'incurred' => 'decimal:2',
        'paid' => 'decimal:2',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(ClaimMovement::class);
    }

    public function reinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class);
    }
}
