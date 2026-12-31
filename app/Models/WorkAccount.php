<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The Google or Microsoft account a person signs in with. Known by the provider's own id, never by the email. */
class WorkAccount extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
