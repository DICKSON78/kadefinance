<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What happened to a case by itself or by a decision. Calls and visits are kept as follow-ups. */
class CollectionCaseEvent extends Model
{
    protected $fillable = ['collection_case_id', 'event', 'note', 'days_late', 'dunning_rule_id', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
