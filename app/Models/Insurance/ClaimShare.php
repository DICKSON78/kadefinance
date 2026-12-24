<?php

namespace App\Models\Insurance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A reinsurer's part of one claim, fixed on the day of the loss. */
class ClaimShare extends Model
{
    protected $table = 'ins_claim_shares';

    protected $guarded = ['id'];

    protected $casts = [
        'share' => 'float',
        'retention' => 'decimal:2',
        'capacity' => 'decimal:2',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function treaty(): BelongsTo
    {
        return $this->belongsTo(Treaty::class);
    }

    public function reinsurer(): BelongsTo
    {
        return $this->belongsTo(Reinsurer::class);
    }

    public function cessions(): HasMany
    {
        return $this->hasMany(ClaimCession::class, 'claim_share_id');
    }
}
