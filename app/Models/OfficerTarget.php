<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a member of staff should reach in a month. */
class OfficerTarget extends Model
{
    public const PARTS = ['clients' => 'New clients', 'loans' => 'Loans paid out', 'lent' => 'Lent (TZS)', 'collected' => 'Collected (TZS)'];

    protected $guarded = ['id'];

    protected $casts = ['month' => 'date', 'clients' => 'integer', 'loans' => 'integer', 'lent' => 'float', 'collected' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
