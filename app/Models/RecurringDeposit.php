<?php

namespace App\Models;

use App\Support\DepositInterest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecurringDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'installment_amount', 'interest_rate',
        'installment_frequency', 'total_installments', 'paid_installments', 'balance',
        'start_date', 'maturity_date', 'status', 'closed_date', 'interest_paid',
        'savings_account_id', 'at_maturity', 'compounding', 'early_cut', 'early_rate', 'tax_withheld', 'paid_into', 'auto_pay', 'early_close_penalty',
        'institution_id', 'branch_id', 'created_by', 'paid_reference', 'cancel_reason', 'grace_days', 'missed_fee', 'told_on',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
        'auto_pay' => 'boolean',
        'told_on' => 'date',
    ];

    public const EVERY = ['weekly' => 'Every week', 'monthly' => 'Every month', 'quarterly' => 'Every three months'];

    /** The day a contribution is due, counted from 0. The deposit matures one period after the last. */
    public static function dueOn(Carbon $start, int $number, string $every): Carbon
    {
        return $every === 'weekly' ? $start->copy()->addWeeks($number) : $start->copy()->addMonthsNoOverflow($number * ($every === 'quarterly' ? 3 : 1));
    }

    /** Ended, or ending within so many days, and nobody said what happens then: somebody has to pay it back. */
    public function scopeEnding(Builder $query, int $days): void
    {
        $query->where(fn (Builder $any) => $any->where('status', 'Matured')->orWhere(fn (Builder $wait) => $wait->where('status', 'Active')->where(fn (Builder $how) => $how->whereNull('at_maturity')->orWhere('at_maturity', 'wait'))->whereDate('maturity_date', '<=', today()->addDays($days))));
    }

    /** Interest on each contribution from the day it was paid, up to maturity. */
    public function interestEarnedBy(Carbon $date): float
    {
        return $this->interestAt((float) $this->interest_rate, $date);
    }

    /** Interest when the deposit is closed on a day. Before the last day the product may give less. */
    public function interestIfClosedOn(Carbon $date): float
    {
        if ($this->early_cut === null || $date->copy()->startOfDay()->gte($this->maturity_date)) {
            return $this->interestEarnedBy($date);
        }
        $days = max(0, (int) $this->start_date->diffInDays($date->copy()->startOfDay()));
        $rate = $this->early_rate === 'held' && $this->product ? min((float) $this->interest_rate, $this->product->rateFor((float) $this->installment_amount * $this->total_installments, $days)) : (float) $this->interest_rate;

        return $this->interestAt(max(0, $rate - (float) $this->early_cut), $date);
    }

    private function interestAt(float $rate, Carbon $date): float
    {
        $end = $date->copy()->startOfDay()->min($this->maturity_date);

        return round($this->installments->whereNotNull('paid_date')->sum(
            fn (RecurringDepositInstallment $installment) => DepositInterest::earned((float) $installment->amount, $rate, $installment->paid_date, $end, $this->compounding ?? 'none')
        ));
    }

    /** What is charged for a contribution that comes after its days of grace. */
    public function feeFor(RecurringDepositInstallment $installment, Carbon $date): float
    {
        return (float) $this->missed_fee > 0 && $installment->due_date->copy()->addDays((int) $this->grace_days)->lt($date->copy()->startOfDay()) ? (float) $this->missed_fee : 0.0;
    }

    /** @return BelongsTo<SavingsAccount, $this> */
    public function savingsAccount(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class);
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function installments()
    {
        return $this->hasMany(RecurringDepositInstallment::class);
    }
}
