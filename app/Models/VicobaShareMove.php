<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shares that changed outside a meeting: Withdrawn, Given to another member, or Used to clear a debt. */
class VicobaShareMove extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'member_id', 'to_member_id', 'type', 'amount', 'moved_on', 'reason', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'moved_on' => 'date'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    /** @return BelongsTo<VicobaMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    /** @return BelongsTo<VicobaMember, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(VicobaMember::class, 'to_member_id');
    }
}
