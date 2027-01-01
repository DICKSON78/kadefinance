<?php

namespace App\Models;

use App\Services\Payroll;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What an employee owes somebody outside, such as HESLB, taken from the salary and handed over. */
class StaffLoan extends Model
{
    public const HESLB = 'HESLB';

    /** Share of the basic salary HESLB asks employers to keep back. */
    public const HESLB_PERCENT = 15;

    protected $fillable = [
        'institution_id', 'employee_id', 'lender', 'reference_no', 'opening_balance', 'percent_of_basic', 'monthly_amount', 'first_month', 'status', 'created_by', 'loan_id',
    ];

    protected $casts = ['opening_balance' => 'float', 'percent_of_basic' => 'float', 'monthly_amount' => 'float'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'lender' => ['required', 'string', 'max:120'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'percent_of_basic' => ['nullable', 'required_without:monthly_amount', 'prohibits:monthly_amount', 'numeric', 'min:0.1', 'max:100'],
            'monthly_amount' => ['nullable', 'required_without:percent_of_basic', 'numeric', 'min:1'],
            'first_month' => ['required', 'date_format:Y-m'],
        ];
    }

    protected static function booted(): void
    {
        $refresh = fn (self $loan) => app(Payroll::class)->refreshDrafts(null, $loan->employee_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    /** A loan of this institution itself, when the employee borrowed here. */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(PayrollSalaryBreakdown::class, 'staff_loan_id');
    }

    public function isRunning(): bool
    {
        return in_array($this->loan?->status, ['Disbursed', 'Active'], true);
    }

    /** Kept back in salaries that are not approved yet. */
    private function inDrafts(): float
    {
        return (float) $this->deductions()->whereHas('salary', fn ($salary) => $salary->where('status', 'Draft'))->sum('amount');
    }

    /** What is left, or null when the lender's balance was not written down. */
    public function balance(bool $withDrafts = false): ?float
    {
        if ($this->loan_id !== null) {
            $left = $this->isRunning() ? (float) $this->loan->outstandingBalance : 0.0;

            return max(0, round($left - ($withDrafts ? $this->inDrafts() : 0), 2));
        }
        if ($this->opening_balance === null) {
            return null;
        }
        $statuses = ['Approved', 'Paid', ...($withDrafts ? ['Draft'] : [])];

        return max(0, round($this->opening_balance - $this->deductions()->whereHas('salary', fn ($salary) => $salary->whereIn('status', $statuses))->sum('amount'), 2));
    }

    /** What to take from a month in which this much basic salary was earned. */
    public function due(float $basic, string $month): float
    {
        if ($this->loan_id !== null) {
            $fallen = $this->isRunning() ? (float) $this->loan->schedules()->whereDate('due_date', '<=', CarbonImmutable::parse($month.'-01')->endOfMonth())->sum('balance') : 0.0;

            return floor(max(0, $fallen - $this->inDrafts()));
        }
        $amount = $this->percent_of_basic !== null ? $basic * $this->percent_of_basic / 100 : (float) $this->monthly_amount;

        return round(min($amount, $this->balance(true) ?? $amount), 2);
    }
}
