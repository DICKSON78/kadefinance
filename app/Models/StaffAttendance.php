<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    public const STATUSES = ['Present', 'Late', 'Absent'];

    protected $fillable = ['institution_id', 'employee_id', 'day', 'status', 'time_in', 'time_out', 'note', 'created_by'];

    protected $casts = ['day' => 'date:Y-m-d'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }
}
