<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Loan extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_no', 'product_id', 'client_id', 'client_type',
        'applied_amount', 'approved_amount', 'disbursed_amount',
        'tenor', 'tenor_unit', 'interest_rate', 'purpose',
        'rate_frequency', 'interest_method', 'amortization_type',
        'grace_period_principal', 'grace_period_interest', 'penalty_rate', 'penalty_type',
        'status', 'application_date', 'approval_date', 'approved_by',
        'disbursement_date', 'disbursed_by', 'maturity_date', 'closed_date',
        'processing_fee', 'insurance_fee', 'other_fees', 'insurer_id', 'insurance_premium', 'total_deductions',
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

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }

    public function claims()
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    /** Everything kept back when the loan is paid out. */
    public function deductions(): float
    {
        return (float) $this->processing_fee + (float) $this->insurance_fee + (float) $this->other_fees;
    }

    public function charges()
    {
        return $this->hasMany(ChargeApplication::class, 'reference_id')->where('reference_type', 'loan');
    }

    /** Calls, visits and promises made about late installments, latest first. */
    public function followUps()
    {
        return $this->hasMany(Collection::class)->latest('last_action_date')->latest('id');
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

    /** The first installment that is not fully paid. */
    public function nextInstallment(): HasOne
    {
        return $this->hasOne(RepaymentSchedule::class)->ofMany(['installment_no' => 'min'], fn ($query) => $query->where('balance', '>', 0));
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

    /**
     * The terms agreed for this loan, in the form RepaymentScheduleCalculator takes.
     *
     * @return array<string, mixed>
     */
    public function terms(): array
    {
        return $this->only([
            'interest_rate', 'rate_frequency', 'interest_method', 'amortization_type',
            'tenor', 'tenor_unit', 'grace_period_principal', 'grace_period_interest',
        ]);
    }

    /** e.g. "24.00% per year, declining balance" */
    public function getRateDescriptionAttribute(): string
    {
        return number_format((float) $this->interest_rate, 2).'% per '.($this->rate_frequency === 'annually' ? 'year' : 'month')
            .', '.($this->interest_method === 'flat' ? 'flat' : 'declining balance');
    }

    public function getPenaltyDescriptionAttribute(): string
    {
        return match (true) {
            (float) $this->penalty_rate <= 0 => 'None',
            $this->penalty_type === 'flat' => 'TZS '.number_format((float) $this->penalty_rate).' once per late installment',
            default => number_format((float) $this->penalty_rate, 2).'% per 30 days on the unpaid principal of a late installment',
        };
    }

    /**
     * Principal, interest and fees owed. Penalties are extra income and never
     * reduce the debt, so they are left out of every figure here.
     */
    public function getTotalDueAttribute()
    {
        $schedule = $this->scheduleTotals();

        return $schedule->installments > 0
            ? (float) $schedule->due
            : (float) $this->applied_amount;
    }

    public function getOutstandingBalanceAttribute()
    {
        $schedule = $this->scheduleTotals();

        if ($schedule->installments > 0) {
            return max(0, round($schedule->due - $schedule->paid, 2));
        }

        $paid = $this->repayments()->selectRaw('COALESCE(SUM(amount - penalty), 0) as paid')->value('paid');

        return max(0, round($this->applied_amount - $paid, 2));
    }

    public function getOutstandingPrincipalAttribute()
    {
        $schedule = $this->scheduleTotals();

        return $schedule->installments > 0
            ? max(0, round($schedule->principal_due, 2))
            : max(0, round($this->applied_amount - $this->repayments()->sum('principal'), 2));
    }

    public function getTotalPaidAttribute()
    {
        return $this->repayments()->sum('amount');
    }

    private function scheduleTotals(): object
    {
        return $this->schedules()->toBase()->selectRaw(
            'COUNT(*) as installments,
             COALESCE(SUM(principal + interest + fees), 0) as due,
             COALESCE(SUM(paid_principal + paid_interest + paid_fees), 0) as paid,
             COALESCE(SUM(principal - paid_principal), 0) as principal_due'
        )->first();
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
