<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The time a member held a post in the group. */
class VicobaTerm extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'member_id', 'role', 'started_on', 'ended_on'];

    protected $casts = ['started_on' => 'date', 'ended_on' => 'date'];

    /** The Microfinance (Community Microfinance Groups) Regulations keep the controller out of the group's leadership and money. */
    public const ROLES = ['Chairperson', 'Secretary', 'Treasurer', 'Money counter', 'Key holder', 'Loan Officer', 'Internal controller'];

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
}
