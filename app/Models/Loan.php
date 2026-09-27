<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Loan extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_no', 'product_id', 'client_id', 'client_type',
        'applied_amount', 'approved_amount', 'disbursed_amount',
        'tenor', 'tenor_unit', 'interest_rate', 'purpose',
        'status', 'application_date', 'approval_date', 'approved_by',
        'disbursement_date', 'disbursed_by', 'maturity_date', 'closed_date',
        'processing_fee', 'insurance_fee', 'total_deductions',
        'guarantor1_id', 'guarantor2_id', 'collateral_details',
        'sector_id', 'institution_id', 'branch_id',
        'loan_officer_id', 'notes', 'created_by',
        'days_overdue', 'classification', 'is_non_accrual',
        'non_accrual_date', 'suspense_months', 'is_dormant', 'dormant_date',
        'written_off_at', 'written_off_amount', 'write_off_reason', 'written_off_by',
        'is_restructured', 'restructured_at', 'restructure_count',
    ];

    protected $casts = [
        'application_date' => 'date',
        'approval_date' => 'date',
        'disbursement_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
        'non_accrual_date' => 'date',
        'dormant_date' => 'date',
        'written_off_at' => 'date',
        'restructured_at' => 'date',
        'is_non_accrual' => 'boolean',
        'is_dormant' => 'boolean',
        'is_restructured' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(LoanProduct::class, 'product_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function guarantor1()
    {
        return $this->belongsTo(Guarantor::class, 'guarantor1_id');
    }

    public function guarantor2()
    {
        return $this->belongsTo(Guarantor::class, 'guarantor2_id');
    }

    public function loanOfficer()
    {
        return $this->belongsTo(User::class, 'loan_officer_id');
    }

    public function schedules()
    {
        return $this->hasMany(RepaymentSchedule::class);
    }

    public function repayments()
    {
        return $this->hasMany(LoanRepayment::class);
    }

    public function collaterals()
    {
        return $this->hasMany(Collateral::class);
    }

    public function provisions()
    {
        return $this->hasMany(LoanProvision::class);
    }

    public function restructures()
    {
        return $this->hasMany(LoanRestructure::class);
    }

    public function getOutstandingPrincipalAttribute()
    {
        return $this->applied_amount
            - $this->repayments()->sum('principal');
    }

    public function getTotalPaidAttribute()
    {
        return $this->repayments()->sum('amount');
    }

    public function getOutstandingBalanceAttribute()
    {
        return max(0, $this->totalDue - $this->totalPaid);
    }

    public function getTotalDueAttribute()
    {
        return $this->applied_amount + $this->schedules()->sum('interest')
            + $this->schedules()->sum('fees');
    }

    public function isActive()
    {
        return in_array($this->status, ['Approved', 'Disbursed', 'Active']);
    }

    public function isOverdue()
    {
        if (! $this->isActive()) {
            return false;
        }
        return $this->schedules()
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->where('due_date', '<', now()->toDateString())
            ->exists();
    }

    public function daysOverdue()
    {
        if (! $this->isActive()) {
            return 0;
        }
        $earliest = $this->schedules()
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->where('due_date', '<', now()->toDateString())
            ->min('due_date');
        return $earliest ? max(0, abs(now()->startOfDay()->diffInDays($earliest))) : 0;
    }
}