<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something an auditor wrote down, what management answered, and how it ended. */
class AuditFinding extends Model
{
    public const RISKS = ['High' => 'red', 'Medium' => 'amber', 'Low' => 'blue'];

    public const STATUSES = ['Open' => 'red', 'Answered' => 'amber', 'Closed' => 'green'];

    protected $guarded = ['id'];

    protected $casts = ['answer_by' => 'date', 'answered_at' => 'datetime', 'closed_at' => 'datetime', 'amount' => 'float'];

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isLate(): bool
    {
        return $this->status === 'Open' && $this->answer_by?->isBefore(today());
    }
}
