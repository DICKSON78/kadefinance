<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollLeave extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'leave_type', 'leave_from', 'leave_to', 'total_days',
        'reason', 'status', 'approved_by', 'approved_at', 'created_by',
    ];

    protected $casts = [
        'leave_from' => 'date',
        'leave_to' => 'date',
        'approved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}