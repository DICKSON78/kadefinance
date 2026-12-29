<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money of the group moved between its box, its bank account and its phone account. */
class VicobaTransfer extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'from_place', 'to_place', 'amount', 'moved_on', 'reference', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'moved_on' => 'date'];

    public const PLACES = ['box' => 'Money box', 'bank' => 'Bank account', 'mobile' => 'Phone account'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }
}
