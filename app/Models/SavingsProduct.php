<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'type',
        'interest_rate', 'interest_frequency', 'interest_posting_frequency', 'interest_method',
        'min_balance', 'min_balance_for_interest', 'min_deposit', 'min_withdrawal',
        'max_withdrawal_per_day', 'withdrawal_limit_count', 'lock_in_period_days', 'days_in_year',
        'min_days', 'max_days', 'compounding', 'early_cut', 'early_rate',
        'posts_itself', 'overdraft_max', 'overdraft_rate', 'dormant_days', 'unclaimed_days',
        'is_active', 'coa_liability', 'coa_interest_expense', 'coa_cash_account',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['is_active' => 'boolean', 'posts_itself' => 'boolean'];

    /** @return HasMany<RateStep, $this> */
    public function rateSteps(): HasMany
    {
        return $this->hasMany(RateStep::class)->orderBy('from_days')->orderBy('from_amount');
    }

    /** The yearly rate for a deposit: of the steps it reaches, the longest one, and then the largest. */
    public function rateFor(float $amount, int $days): float
    {
        $step = $this->rateSteps->filter(fn (RateStep $step) => $step->from_days <= $days && $step->from_amount <= $amount)
            ->sortBy([['from_days', 'desc'], ['from_amount', 'desc']])->first();

        return (float) ($step?->rate ?? $this->interest_rate);
    }

    public function accounts()
    {
        return $this->hasMany(SavingsAccount::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
