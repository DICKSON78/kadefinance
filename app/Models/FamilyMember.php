<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody in the household of a client. */
class FamilyMember extends Model
{
    public const RELATIONSHIPS = ['Spouse', 'Child', 'Parent', 'Brother or sister', 'Other relative'];

    protected $guarded = ['id'];

    protected $casts = ['date_of_birth' => 'date', 'is_dependent' => 'boolean', 'heir_share' => 'float'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** The same person, when they are a client of ours too. */
    public function asClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'same_client_id');
    }
}
