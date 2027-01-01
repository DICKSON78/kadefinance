<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollSalary extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'payroll_month', 'payroll_run_id', 'basic_salary', 'total_earnings',
        'total_deductions', 'gross_pay', 'taxable_pay', 'net_pay', 'benefits', 'working_days', 'present_days', 'lop_days',
        'paid_leaves', 'status', 'payment_date', 'payment_mode', 'notes', 'journal_id',
        'approved_by', 'approved_at', 'slip_code', 'slip_due_at', 'slip_sent_at', 'slip_way', 'slip_seen_at',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'approved_at' => 'datetime',
        'basic_salary' => 'decimal:2',
        'total_earnings' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'gross_pay' => 'decimal:2',
        'net_pay' => 'decimal:2',
        'benefits' => 'decimal:2',
        'taxable_pay' => 'decimal:2',
        'working_days' => 'float',
        'present_days' => 'float',
        'lop_days' => 'float',
        'paid_leaves' => 'float',
        'slip_due_at' => 'datetime',
        'slip_sent_at' => 'datetime',
        'slip_seen_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function run()
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function breakdowns()
    {
        return $this->hasMany(PayrollSalaryBreakdown::class, 'salary_id');
    }

    public function journal()
    {
        return $this->belongsTo(JournalEntry::class, 'journal_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
