<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody promised to do at a video meeting. */
class OnlineMeetingTask extends Model
{
    protected $fillable = ['institution_id', 'online_meeting_id', 'what', 'who', 'user_id', 'due_on', 'done_at'];

    protected $casts = ['due_on' => 'date', 'done_at' => 'datetime'];

    /** @return BelongsTo<OnlineMeeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(OnlineMeeting::class, 'online_meeting_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLate(): bool
    {
        return $this->done_at === null && $this->due_on !== null && $this->due_on->lt(today());
    }
}
