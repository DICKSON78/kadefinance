<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RepaymentSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'loan_id', 'installment_no', 'due_date', 'start_date',
        'principal', 'interest', 'interest_brought', 'fees', 'penalty', 'total',
        'paid_principal', 'paid_interest', 'paid_fees', 'paid_penalty',
        'paid_total', 'balance', 'status', 'paid_at', 'penalty_accrued_to',
    ];

    protected $casts = [
        'due_date' => 'date',
        'start_date' => 'date',
        'paid_at' => 'datetime',
        'penalty_accrued_to' => 'date',
    ];

    /** Belongs to the loan's institution even when created without a signed-in user. */
    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->institution_id ??= Loan::withoutGlobalScopes()->whereKey($model->loan_id)->value('institution_id');
        });
    }

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    /** Principal, interest and fees still owed on this installment (penalties excluded). */
    public function unpaid(): float
    {
        return max(0, round(
            $this->principal + $this->interest + $this->fees
            - $this->paid_principal - $this->paid_interest - $this->paid_fees,
            2
        ));
    }

    /**
     * Interest earned up to a date, spread evenly by day from start_date to due_date.
     * Before the installment's period starts only what was brought over from older ones is earned, all of it once due.
     */
    public function interestEarnedBy(Carbon $date): float
    {
        if (! $this->due_date || ! $this->start_date || $date->gte($this->due_date)) {
            return (float) $this->interest;
        }
        $brought = min((float) $this->interest, (float) $this->interest_brought);
        if ($date->lte($this->start_date)) {
            return $brought;
        }

        return $brought + round(($this->interest - $brought) * $this->start_date->diffInDays($date) / $this->start_date->diffInDays($this->due_date));
    }

    public function isFullyPaid(): bool
    {
        return $this->unpaid() <= 0;
    }
}
