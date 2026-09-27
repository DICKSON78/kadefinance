<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterMeetingAttendance extends Model
{
    protected $table = 'center_meeting_attendance';

    protected $fillable = [
        'meeting_id', 'client_id', 'present', 'collected_amount', 'status',
    ];

    protected $casts = ['present' => 'boolean'];

    public function meeting()
    {
        return $this->belongsTo(\App\Models\CenterMeeting::class);
    }

    public function client()
    {
        return $this->belongsTo(\App\Models\Client::class);
    }
}
