<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A borrower asks to pay nothing on one due date. When it is agreed, that installment and the later ones move on by one period. */
class SkipRequest extends Model
{
    public const WAITING = 'Waiting';

    public const AGREED = 'Agreed';

    public const REFUSED = 'Refused';

    protected $guarded = ['id'];

    protected $casts = ['due_on' => 'date', 'decided_at' => 'datetime', 'by_client' => 'boolean'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
