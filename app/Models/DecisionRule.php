<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing the institution looks at before it lends, and what follows from it. */
class DecisionRule extends Model
{
    public const TESTS = ['lt' => 'is less than', 'lte' => 'is at most', 'gt' => 'is more than', 'gte' => 'is at least', 'eq' => 'is exactly', 'unknown' => 'is not known'];

    public const OUTCOMES = ['refuse' => 'Refuse the loan', 'refer' => 'Only a director may approve, with a reason', 'note' => 'Show a warning', 'points' => 'Change the score'];

    protected $guarded = ['id'];

    protected $casts = ['value' => 'float', 'points' => 'integer', 'is_active' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class);
    }
}
