<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollSalaryBreakdown extends Model
{
    use HasFactory;

    protected $fillable = ['salary_id', 'payhead_id', 'payhead_name', 'type', 'amount', 'advance_id', 'staff_loan_id', 'loan_repayment_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function salary()
    {
        return $this->belongsTo(PayrollSalary::class, 'salary_id');
    }

    public function advance()
    {
        return $this->belongsTo(StaffAdvance::class, 'advance_id');
    }

    public function staffLoan()
    {
        return $this->belongsTo(StaffLoan::class, 'staff_loan_id');
    }

    /** Which return or lender the money goes to, or null when it stays inside. */
    public function dueTo(): ?string
    {
        return match (true) {
            // A loan of our own is paid at once; nobody outside waits for it.
            $this->staff_loan_id !== null && $this->staffLoan?->loan_id !== null => null,
            $this->staff_loan_id !== null => $this->staffLoan?->lender === StaffLoan::HESLB ? 'heslb' : 'lender',
            str_starts_with((string) $this->payhead?->category, 'stat-') => $this->payhead->category,
            default => null,
        };
    }

    public function loanRepayment()
    {
        return $this->belongsTo(LoanRepayment::class, 'loan_repayment_id');
    }

    public function payhead()
    {
        return $this->belongsTo(PayrollPayhead::class, 'payhead_id');
    }
}
