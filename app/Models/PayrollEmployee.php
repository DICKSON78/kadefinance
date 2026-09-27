<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollEmployee extends Model
{
    use HasFactory;

    protected $fillable = [
        'emp_no', 'user_id', 'first_name', 'last_name', 'gender', 'dob', 'phone', 'email',
        'address', 'designation', 'department', 'employment_type', 'joining_date', 'exit_date',
        'bank_name', 'bank_account_no', 'basic_salary', 'status', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'dob' => 'date',
        'joining_date' => 'date',
        'exit_date' => 'date',
        'basic_salary' => 'decimal:2',
    ];

    public function getFullNameAttribute()
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function payheads()
    {
        return $this->hasMany(PayrollEmployeePayhead::class, 'employee_id');
    }

    public function activePayheads()
    {
        return $this->hasMany(PayrollEmployeePayhead::class, 'employee_id')->where('is_active', true);
    }

    public function salaries()
    {
        return $this->hasMany(PayrollSalary::class, 'employee_id');
    }

    public function leaves()
    {
        return $this->hasMany(PayrollLeave::class, 'employee_id');
    }
}