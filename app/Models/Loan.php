<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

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
        'group_id', 'repayment_source', 'monthly_income', 'monthly_expenses', 'other_installments', 'payout_method', 'payout_account',
        'approval_note', 'refinances_loan_id', 'refinanced_amount',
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

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    /** What the borrower keeps each month after living costs and other loans; null when it was never asked. */
    public function monthlyCapacity(): ?float
    {
        return $this->monthly_income === null
            ? null
            : (float) $this->monthly_income - (float) $this->monthly_expenses - (float) $this->other_installments;
    }

    /** The largest installment, brought to a month whatever the tenor unit is. */
    public function monthlyInstallment(): float
    {
        return round((float) $this->schedules->max('total') * (['weeks' => 52 / 12, 'days' => 365 / 12][$this->tenor_unit] ?? 1), 2);
    }

    /** The share of what is left each month that this loan takes; null when income was never asked. */
    public function installmentShare(): ?float
    {
        $left = $this->monthlyCapacity();

        return $left === null ? null : ($left > 0 ? round($this->monthlyInstallment() / $left * 100, 1) : 999.0);
    }

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }

    public function claims()
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    /** The running loan this one clears when it is paid out (a top-up). */
    public function refinances()
    {
        return $this->belongsTo(self::class, 'refinances_loan_id');
    }

    /** Everything kept back when the loan is paid out. */
    public function deductions(): float
    {
        return (float) $this->processing_fee + (float) $this->insurance_fee + (float) $this->other_fees + (float) $this->refinanced_amount;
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

    /**
     * A restructured loan stays at least Substandard until four installments in a row are paid
     * in full under the new terms (GN 679 of 2019, reg. 44; SACCOS reg. 40).
     */
    public function inRestructureWatch(): bool
    {
        if (! $this->is_restructured) {
            return false;
        }

        // Installments created by the restructure start on the day it was approved.
        $since = $this->schedules->sortBy('due_date')
            ->filter(fn (RepaymentSchedule $row) => ! $this->restructured_at || ($row->start_date ?? $row->due_date)?->gte($this->restructured_at));

        return $since->takeWhile(fn (RepaymentSchedule $row) => $row->isFullyPaid())->count() < 4;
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
