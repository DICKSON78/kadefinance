<?php

namespace App\Models;

use App\Services\Payroll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    public const STATUSES = ['Present', 'Late', 'Absent'];

    protected $fillable = ['institution_id', 'employee_id', 'day', 'status', 'time_in', 'time_out', 'note', 'created_by'];

    protected $casts = ['day' => 'date:Y-m-d'];

    protected static function booted(): void
    {
        $refresh = fn (self $entry) => app(Payroll::class)->refreshDrafts($entry->day->format('Y-m'), $entry->employee_id);
        static::saved(fn (self $entry) => ($entry->wasRecentlyCreated ? $entry->status === 'Absent' : $entry->wasChanged('status')) && $refresh($entry));
        static::deleted(fn (self $entry) => $entry->status === 'Absent' && $refresh($entry));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }
}
