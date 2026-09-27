<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'run_no', 'payroll_month', 'total_employees', 'total_gross', 'total_deductions',
        'total_net', 'status', 'processed_by', 'processed_at', 'journal_id',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'total_gross' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_net' => 'decimal:2',
    ];

    public function salaries()
    {
        return $this->hasMany(PayrollSalary::class, 'payroll_run_id');
    }

    public function processedBy()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}