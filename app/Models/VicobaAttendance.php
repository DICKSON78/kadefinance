<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether a member came to a meeting. */
class VicobaAttendance extends Model
{
    protected $fillable = ['institution_id', 'group_id', 'meeting_id', 'member_id', 'status'];

    protected $casts = [];

    public const STATUSES = ['Present', 'Late', 'Absent', 'Excused'];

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

    /** @return BelongsTo<VicobaMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(VicobaMeeting::class, 'meeting_id');
    }
}
