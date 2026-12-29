<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One cashier's cash from opening the drawer to counting it. */
class TillSession extends Model
{
    protected $fillable = [
        'institution_id', 'branch_id', 'user_id', 'opened_at', 'opening_amount', 'after_journal_id', 'last_journal_id',
        'closed_at', 'expected_amount', 'counted_amount', 'difference', 'note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = [
        'opened_at' => 'datetime', 'closed_at' => 'datetime', 'reviewed_at' => 'datetime',
        'opening_amount' => 'float', 'expected_amount' => 'float', 'counted_amount' => 'float', 'difference' => 'float',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<TillMovement, $this> */
    public function safeMovements(): HasMany
    {
        return $this->hasMany(TillMovement::class);
    }

    public static function openFor(User $user): ?self
    {
        return self::where('user_id', $user->id)->whereNull('closed_at')->first();
    }
}
