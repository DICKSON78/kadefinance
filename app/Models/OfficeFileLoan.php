<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody took the paper itself out of the cabinet. */
class OfficeFileLoan extends Model
{
    protected $fillable = ['institution_id', 'office_file_id', 'user_id', 'name', 'reason', 'taken_at', 'back_by', 'returned_at', 'given_by'];

    protected $casts = ['taken_at' => 'datetime', 'back_by' => 'date', 'returned_at' => 'datetime'];

    /** @return BelongsTo<OfficeFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(OfficeFile::class, 'office_file_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeOut(Builder $query): void
    {
        $query->whereNull('returned_at');
    }

    public function isLate(): bool
    {
        return $this->returned_at === null && $this->back_by->lt(today());
    }
}
