<?php

namespace App\Models\Insurance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A change of the money set aside, or money paid out or recovered. */
class ClaimMovement extends Model
{
    protected $table = 'ins_claim_movements';

    protected $guarded = ['id'];

    protected $casts = [
        'moved_on' => 'date',
        'amount' => 'decimal:2',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cessions(): HasMany
    {
        return $this->hasMany(ClaimCession::class, 'movement_id');
    }
}
