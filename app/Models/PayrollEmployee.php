<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PayrollEmployee extends Model
{
    use HasFactory;

    protected $fillable = [
        'emp_no', 'user_id', 'first_name', 'last_name', 'gender', 'dob', 'phone', 'email',
        'address', 'designation', 'department', 'employment_type', 'joining_date', 'exit_date',
        'bank_name', 'bank_account_no', 'basic_salary', 'status', 'institution_id', 'branch_id', 'created_by',
        'middle_name', 'marital_status', 'nationality', 'id_type', 'id_number', 'nssf_no', 'tin', 'bank_branch',
        'emergency_name', 'emergency_relationship', 'emergency_phone', 'place_of_recruitment', 'job_description',
        'weekly_hours', 'probation_ends_on', 'contract_ends_on', 'exit_reason',
    ];

    protected $casts = [
        'dob' => 'date',
        'joining_date' => 'date',
        'exit_date' => 'date',
        'probation_ends_on' => 'date',
        'contract_ends_on' => 'date',
        'weekly_hours' => 'float',
        'basic_salary' => 'decimal:2',
    ];

    public function getFullNameAttribute()
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class, 'employee_id');
    }

    public function advances(): HasMany
    {
        return $this->hasMany(StaffAdvance::class, 'employee_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(StaffRecord::class, 'employee_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'employee_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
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
