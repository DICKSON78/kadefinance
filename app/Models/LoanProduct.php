<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanProduct extends Model
{
    use HasFactory;

    /** How the days of a period become interest. */
    public const DAY_COUNTS = [
        'periods' => 'Every period is the same', 'actual_365' => 'Real days, of a year of 365', 'actual_360' => 'Real days, of a year of 360', 'actual_actual' => 'Real days, of the real year',
    ];

    /** What the interest rate is counted for. */
    public const RATE_PERIODS = ['monthly' => 'per month', 'annually' => 'per year', 'once' => 'for the whole loan'];

    protected $fillable = [
        'name', 'code', 'description',
        'interest_method', 'amortization_type', 'repayment_strategy',
        'interest_rate', 'rate_frequency', 'repayment_frequency',
        'min_amount', 'max_amount', 'min_duration', 'max_duration', 'duration_unit',
        'processing_fee_pct', 'insurance_pct', 'insurer_id',
        'penalty_rate', 'penalty_type',
        'grace_period_principal', 'grace_period_interest',
        'requires_collateral', 'requires_guarantors', 'max_installment_share', 'gives', 'currency',
        'base_rate_id', 'rate_margin', 'installment_fee', 'installment_fee_pct',
        'pay_order', 'pay_order_late', 'pays_oldest_first', 'penalty_grace_days', 'round_to', 'day_count', 'broken_interest', 'prepay_pct', 'down_payment_pct', 'deposit_pct',
        'min_cover', 'own_savings_pct', 'guaranteed_pct', 'cooling_days', 'is_only_loan', 'cycle_limits',
        'loan_category_id', 'min_score', 'bureau_days', 'papers', 'is_from_sales', 'sales_share', 'sales_near_pct', 'sales_breach_pct',
        'coa_loan_receivable', 'coa_interest_income', 'coa_fee_income',
        'coa_penalty_income', 'coa_cash_account',
        'is_active', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'pays_oldest_first' => 'boolean',
        'broken_interest' => 'boolean',
        'requires_collateral' => 'boolean',
        'is_only_loan' => 'boolean',
        'is_from_sales' => 'boolean',
        'cycle_limits' => 'array',
        'papers' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * The terms a new loan on this product starts with.
     *
     * @return array<string, mixed>
     */
    public function loanTerms(): array
    {
        return [
            'interest_rate' => $this->base_rate_id ? $this->baseRate?->rateFor(today(), (float) $this->rate_margin, $this->rate_frequency) ?? $this->interest_rate : $this->interest_rate,
            'base_rate_id' => $this->base_rate_id,
            'rate_margin' => $this->rate_margin ?? 0,
            'installment_fee' => $this->installment_fee ?? 0,
            'installment_fee_pct' => $this->installment_fee_pct ?? 0,
            'rate_frequency' => $this->rate_frequency ?? 'monthly',
            'interest_method' => $this->interest_method ?? 'declining_balance',
            'amortization_type' => $this->amortization_type ?? 'equal_installments',
            'tenor_unit' => $this->duration_unit ?? 'months',
            'grace_period_principal' => $this->grace_period_principal ?? 0,
            'grace_period_interest' => $this->grace_period_interest ?? 0,
            'penalty_rate' => $this->penalty_rate ?? 0,
            'penalty_type' => $this->penalty_type ?? 'percentage',
            'min_cover' => $this->min_cover ?? 0,
            'pay_order' => $this->pay_order,
            'pay_order_late' => $this->pay_order_late,
            'pays_oldest_first' => $this->pays_oldest_first ?? false,
            'penalty_grace_days' => $this->penalty_grace_days ?? 0,
            'round_to' => $this->round_to ?? 0,
            'day_count' => $this->day_count ?? 'periods',
            'broken_interest' => $this->broken_interest ?? true,
            'prepay_pct' => $this->prepay_pct ?? 0,
            'down_payment_pct' => $this->down_payment_pct ?? 0,
            'deposit_pct' => $this->deposit_pct ?? 0,
            'sales_share' => $this->is_from_sales ? $this->sales_share : 0,
            'sales_near_pct' => $this->is_from_sales ? $this->sales_near_pct : 0,
            'sales_breach_pct' => $this->is_from_sales ? $this->sales_breach_pct : 0,
        ];
    }

    /** @return array<string, string> Every order in which a payment can be shared out. */
    public static function payOrders(): array
    {
        $names = ['interest' => 'interest', 'fees' => 'fees', 'penalty' => 'late charges', 'principal' => 'principal'];
        $orders = [[]];
        foreach ($names as $ignored) {
            $orders = array_merge(...array_map(fn (array $order) => array_map(fn (string $part) => [...$order, $part], array_values(array_diff(array_keys($names), $order))), $orders));
        }

        return collect($orders)->mapWithKeys(fn (array $order) => [implode(',', $order) => ucfirst(implode(', ', array_map(fn (string $part) => $names[$part], $order)))])->all();
    }

    public function baseRate(): BelongsTo
    {
        return $this->belongsTo(BaseRate::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LoanCategory::class, 'loan_category_id');
    }

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }

    public function loans()
    {
        return $this->hasMany(Loan::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
