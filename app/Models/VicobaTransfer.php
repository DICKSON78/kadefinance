<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money of the group moved between its box, its bank account and its phone account. */
class VicobaTransfer extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'from_place', 'to_place', 'amount', 'moved_on', 'reference', 'note', 'created_by', 'reversed_at', 'reversed_by', 'reversal_reason'];

    protected $casts = ['amount' => 'decimal:2', 'moved_on' => 'date', 'reversed_at' => 'datetime'];

    public const PLACES = ['box' => 'Money box', 'bank' => 'Bank account', 'mobile' => 'Phone account', 'office' => 'Kept with us'];

    /** Where a group itself can pay and be paid. Money is kept with us only when a member paid through our phone account. */
    public const OWN = ['box', 'bank', 'mobile'];

    protected static function booted(): void
    {
        static::addGlobalScope('not_reversed', fn (Builder $query) => $query->whereNull($query->qualifyColumn('reversed_at')));
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }
}
