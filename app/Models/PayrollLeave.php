<?php

namespace App\Models;

use App\Services\Payroll;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollLeave extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'leave_type', 'leave_from', 'leave_to', 'total_days',
        'reason', 'status', 'approved_by', 'approved_at', 'created_by', 'expected_on', 'is_granted',
    ];

    protected $casts = [
        'leave_from' => 'date',
        'leave_to' => 'date',
        'approved_at' => 'datetime',
        'expected_on' => 'date',
        'is_granted' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Leave that is paid in part or not at all changes a salary still in draft.
        static::saved(fn (self $leave) => in_array('Approved', [$leave->status, $leave->getPrevious()['status'] ?? null], true) && app(Payroll::class)->refreshDrafts(null, $leave->employee_id));
        static::deleted(fn (self $leave) => $leave->status === 'Approved' && app(Payroll::class)->refreshDrafts(null, $leave->employee_id));
    }

    public function employee()
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
