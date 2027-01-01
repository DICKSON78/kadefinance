<?php

namespace App\Models;

use App\Support\DepositInterest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'principal_amount', 'interest_rate',
        'tenor_days', 'start_date', 'maturity_date', 'expected_interest', 'maturity_amount',
        'auto_renewal', 'status', 'closed_date', 'early_close_penalty',
        'interest_paid', 'renewed_from_id', 'savings_account_id', 'at_maturity', 'compounding', 'early_cut', 'early_rate',
        'tax_withheld', 'paid_into', 'payment_method', 'interest_every', 'interest_paid_out', 'interest_paid_until',
        'institution_id', 'branch_id', 'created_by', 'payer_reference', 'paid_reference', 'cancel_reason', 'told_on',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
        'auto_renewal' => 'boolean',
        'interest_paid_until' => 'date',
        'told_on' => 'date',
    ];

    /** What happens by itself on the last day. */
    public const AT_MATURITY = [
        'wait' => 'Wait for the client', 'renew' => 'Start again with the interest added', 'renew_principal' => 'Start again, interest to savings', 'savings' => 'Everything to savings',
    ];

    public const INTEREST_EVERY = ['end' => 'At the end', 'month' => 'Every month', 'quarter' => 'Every three months'];

    /** Ended, or ending within so many days, and nobody said what happens then: somebody has to pay it back. */
    public function scopeEnding(Builder $query, int $days): void
    {
        $query->where(fn (Builder $any) => $any->where('status', 'Matured')->orWhere(fn (Builder $wait) => $wait->where('status', 'Active')->where(fn (Builder $how) => $how->whereNull('at_maturity')->orWhere('at_maturity', 'wait'))->whereDate('maturity_date', '<=', today()->addDays($days))));
    }

    /** Interest for the days held, up to maturity. */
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
        $rate = $this->early_rate === 'held' && $this->product ? min((float) $this->interest_rate, $this->product->rateFor((float) $this->principal_amount, $days)) : (float) $this->interest_rate;

        return $this->interestAt(max(0, $rate - (float) $this->early_cut), $date);
    }

    private function interestAt(float $rate, Carbon $date): float
    {
        return round(DepositInterest::earned((float) $this->principal_amount, $rate, $this->start_date, $date->copy()->startOfDay()->min($this->maturity_date), $this->compounding ?? 'none'));
    }

    /** What of it stands behind loans today. */
    public function guaranteed(): float
    {
        return round(LoanGuarantee::withoutGlobalScopes()->where('fixed_deposit_id', $this->id)->standing()->get()->sum(fn (LoanGuarantee $guarantee) => $guarantee->left()), 2);
    }

    /** @return BelongsTo<SavingsAccount, $this> Where interest, or the whole deposit, goes. */
    public function savingsAccount(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
