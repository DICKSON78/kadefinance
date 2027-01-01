<?php

namespace App\Models;

use App\Support\MoneyPlaces;
use Carbon\CarbonInterface;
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
        'is_resident', 'is_secondary', 'pay_method', 'phone_network', 'phone_money_no', 'work_days',
        'weekly_hours', 'probation_ends_on', 'contract_ends_on', 'exit_reason', 'exit_kind',
    ];

    protected $casts = [
        'dob' => 'date',
        'joining_date' => 'date',
        'exit_date' => 'date',
        'probation_ends_on' => 'date',
        'contract_ends_on' => 'date',
        'weekly_hours' => 'float',
        'is_resident' => 'boolean',
        'is_secondary' => 'boolean',
        'work_days' => 'integer',
        'basic_salary' => 'decimal:2',
    ];

    public static function nextNumber(): string
    {
        $number = self::count();
        do {
            $code = 'EMP-'.str_pad((string) ++$number, 3, '0', STR_PAD_LEFT);
        } while (self::where('emp_no', $code)->exists());

        return $code;
    }

    /** Tax and social security apply to every employee from the first salary. What is there already stays. */
    public function addStatutoryPayheads(int $userId): void
    {
        $has = PayrollEmployeePayhead::inForce($this, today(), today())->pluck('payhead_id');
        PayrollPayhead::where('category', 'like', 'stat-%')->where('status', 'Active')->whereNotIn('id', $has)->get()->each(fn (PayrollPayhead $payhead) => PayrollEmployeePayhead::create([
            'employee_id' => $this->id, 'payhead_id' => $payhead->id, 'amount' => 0, 'effective_from' => $this->joining_date ?? today(), 'is_active' => true, 'created_by' => $userId,
        ]));
    }

    public function getFullNameAttribute()
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]));
    }

    /** What the employee earned a month on one day. Before the first change on record, the oldest one known. */
    public function basicOn(CarbonInterface $day): float
    {
        $pays = $this->pays->sortBy('effective_from');

        return (float) (($pays->last(fn (StaffPay $pay) => $pay->effective_from->toDateString() <= $day->toDateString()) ?? $pays->first())->basic_salary ?? $this->basic_salary);
    }

    /** Where the salary goes, and what is missing for it. */
    public function payPlace(): string
    {
        return match ($this->pay_method) {
            'Mobile_Money' => trim(MoneyPlaces::name('Mobile_Money', $this->phone_network).' '.$this->phone_money_no),
            'Cash' => 'Cash in hand',
            default => implode(', ', array_filter([$this->bank_name, $this->bank_branch, $this->bank_account_no])),
        };
    }

    public function canBePaidBy(string $method): bool
    {
        return match ($method) {
            'Mobile_Money' => filled($this->phone_network) && MoneyPlaces::phone($this->phone_money_no) !== null,
            'Bank' => filled($this->bank_name) && filled($this->bank_account_no),
            default => true,
        };
    }

    public function pays(): HasMany
    {
        return $this->hasMany(StaffPay::class, 'employee_id');
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(StaffBenefit::class, 'employee_id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(StaffClaim::class, 'employee_id');
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(StaffAppraisal::class, 'employee_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class, 'employee_id');
    }

    public function advances(): HasMany
    {
        return $this->hasMany(StaffAdvance::class, 'employee_id');
    }

    public function staffLoans(): HasMany
    {
        return $this->hasMany(StaffLoan::class, 'employee_id');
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

    public function salaries()
    {
        return $this->hasMany(PayrollSalary::class, 'employee_id');
    }

    public function leaves()
    {
        return $this->hasMany(PayrollLeave::class, 'employee_id');
    }
}
