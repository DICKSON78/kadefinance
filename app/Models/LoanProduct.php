<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoanProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'description',
        'interest_method', 'amortization_type', 'repayment_strategy',
        'interest_rate', 'rate_frequency', 'repayment_frequency',
        'min_amount', 'max_amount', 'min_duration', 'max_duration', 'duration_unit',
        'processing_fee_pct', 'insurance_pct', 'insurer_id',
        'penalty_rate', 'penalty_type',
        'grace_period_principal', 'grace_period_interest',
        'requires_collateral', 'requires_guarantors', 'max_installment_share',
        'coa_loan_receivable', 'coa_interest_income', 'coa_fee_income',
        'coa_penalty_income', 'coa_cash_account',
        'is_active', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'requires_collateral' => 'boolean',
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
            'interest_rate' => $this->interest_rate,
            'rate_frequency' => $this->rate_frequency ?? 'monthly',
            'interest_method' => $this->interest_method ?? 'declining_balance',
            'amortization_type' => $this->amortization_type ?? 'equal_installments',
            'tenor_unit' => $this->duration_unit ?? 'months',
            'grace_period_principal' => $this->grace_period_principal ?? 0,
            'grace_period_interest' => $this->grace_period_interest ?? 0,
            'penalty_rate' => $this->penalty_rate ?? 0,
            'penalty_type' => $this->penalty_type ?? 'percentage',
        ];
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
