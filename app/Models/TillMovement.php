<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cash between the safe of a branch and an open drawer. */
class TillMovement extends Model
{
    protected $fillable = ['institution_id', 'till_session_id', 'amount', 'note', 'created_by'];

    protected $casts = ['amount' => 'float'];

    /** @return BelongsTo<TillSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TillSession::class, 'till_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
