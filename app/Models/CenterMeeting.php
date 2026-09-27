<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterMeeting extends Model
{
    protected $fillable = [
        'center_id', 'meeting_date', 'meeting_time', 'status', 'notes', 'created_by',
    ];

    protected $casts = ['meeting_date' => 'date'];

    public function center()
    {
        return $this->belongsTo(\App\Models\Center::class);
    }

    public function attendance()
    {
        return $this->hasMany(\App\Models\CenterMeetingAttendance::class, 'meeting_id');
    }
}
