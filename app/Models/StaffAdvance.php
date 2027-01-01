<?php

namespace App\Models;

use App\Services\Payroll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money lent to an employee and taken back from the salary, month by month. */
class StaffAdvance extends Model
{
    protected $fillable = [
        'institution_id', 'employee_id', 'amount', 'months', 'first_month', 'reason', 'status',
        'payment_method', 'paid_on', 'decision_note', 'decided_by', 'created_by',
    ];

    protected $casts = ['amount' => 'decimal:2', 'months' => 'integer', 'paid_on' => 'date'];

    protected static function booted(): void
    {
        // Money handed out while a draft is open is taken back from that draft at once.
        static::saved(fn (self $advance) => ($advance->wasRecentlyCreated ? $advance->status === 'Active' : $advance->wasChanged(['status', 'amount', 'months', 'first_month']))
            && app(Payroll::class)->refreshDrafts(null, $advance->employee_id));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(StaffAdvancePayment::class, 'advance_id');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(PayrollSalaryBreakdown::class, 'advance_id');
    }

    public function installment(): float
    {
        return ceil((float) $this->amount / max(1, $this->months));
    }

    /** What the employee still owes: only approved salaries have really paid something back. */
    public function balance(): float
    {
        return $this->lessPaid(['Approved', 'Paid']);
    }

    /** What no salary covers yet, drafts included, so two open months never take the same money. */
    public function notYetTaken(): float
    {
        return $this->lessPaid(['Draft', 'Approved', 'Paid']);
    }

    public function closeWhenRepaid(): void
    {
        if ($this->status === 'Active' && $this->balance() <= 0) {
            $this->update(['status' => 'Repaid']);
        }
    }

    /** @param  list<string>  $statuses */
    private function lessPaid(array $statuses): float
    {
        $taken = $this->deductions()->whereHas('salary', fn ($salary) => $salary->whereIn('status', $statuses))->sum('amount');

        return max(0, round((float) $this->amount - $taken - $this->payments()->sum('amount'), 2));
    }
}
